<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Terminal;

use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Theme\Mode;
use DrevOps\PhpTui\Translation\Translator;

/**
 * Thin terminal I/O: raw mode, alternate screen, mouse, size, render, restore.
 *
 * Switching raw mode, querying the background, running a command and raising a
 * signal need a real TTY or process, so they are excluded from coverage. The
 * input, the output and the size probes are injectable, so they are testable.
 *
 * @package DrevOps\PhpTui\Terminal
 */
class Terminal {

  /**
   * The number of background-query polls before giving up.
   */
  protected const int QUERY_POLLS = 3;

  /**
   * The per-poll wait for a background-query reply, in microseconds.
   */
  protected const int QUERY_POLL_INTERVAL_US = 100000;

  /**
   * The width assumed when no probe reports one, in columns.
   */
  protected const int FALLBACK_COLUMNS = 80;

  /**
   * The height assumed when no probe reports one, in rows.
   */
  protected const int FALLBACK_ROWS = 24;

  /**
   * The shortest time between 2 foreground probes with no SIGCONT, in ns.
   */
  protected const int RECLAIM_INTERVAL_NS = 1000000000;

  /**
   * How long input must be quiet before it counts as dropped, in microseconds.
   */
  protected const int DISCARD_QUIET_US = 50000;

  /**
   * The longest time spent dropping input, in nanoseconds.
   */
  protected const int DISCARD_LIMIT_NS = 1000000000;

  /**
   * The output stream.
   *
   * @var resource
   */
  protected $output;

  /**
   * The input stream.
   *
   * @var resource
   */
  protected $input;

  /**
   * The background SGR each rendered frame is washed with, or NULL for none.
   */
  protected ?string $background = NULL;

  /**
   * The probed [columns, rows], detected once per instance; NULL until probed.
   *
   * @var array{int,int}|null
   */
  protected ?array $size = NULL;

  /**
   * Whether a SIGWINCH handler is installed.
   *
   * While it is, the size is re-read only after the signal arrives.
   */
  protected bool $isWatching = FALSE;

  /**
   * Whether a SIGWINCH arrived since the size was last re-read.
   */
  protected bool $isSignalled = FALSE;

  /**
   * Whether asynchronous signals were on before watchResize() turned them on.
   */
  protected bool $isAsyncSignalsOn = FALSE;

  /**
   * The SIGWINCH handler installed before watchResize() replaced it.
   *
   * @var callable|int
   */
  protected mixed $resizeHandler = 0;

  /**
   * Whether stream_select() can wait on the input; NULL until probed.
   */
  protected ?bool $isInputSelectable = NULL;

  /**
   * Whether the process is suspended and not yet reclaimed.
   */
  protected bool $isSuspended = FALSE;

  /**
   * Whether a SIGCONT arrived since reclaim() last probed the foreground.
   */
  protected bool $isContinued = FALSE;

  /**
   * The clock reading, in nanoseconds, when reclaim() last probed.
   */
  protected int $probed = 0;

  /**
   * Whether asynchronous signals were on before suspend() turned them on.
   */
  protected bool $isContinueAsyncSignalsOn = FALSE;

  /**
   * The SIGCONT handler installed before suspend() replaced it.
   *
   * @var callable|int
   */
  protected mixed $continueHandler = 0;

  /**
   * Construct a terminal.
   *
   * @param mixed $output
   *   The output stream resource (defaults to STDOUT).
   * @param mixed $input
   *   The input stream resource (defaults to STDIN).
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a non-NULL argument is not a stream resource - failing loudly
   *   instead of silently rewiring I/O to the real STDOUT/STDIN.
   */
  public function __construct(mixed $output = NULL, mixed $input = NULL) {
    if ($output !== NULL && !is_resource($output)) {
      throw new FormException(Translator::t('The output stream must be a resource or NULL.'));
    }

    if ($input !== NULL && !is_resource($input)) {
      throw new FormException(Translator::t('The input stream must be a resource or NULL.'));
    }

    $this->output = $output ?? STDOUT;
    $this->input = $input ?? STDIN;
  }

  /**
   * Write text to the output.
   *
   * @param string $text
   *   The text.
   */
  public function write(string $text): void {
    fwrite($this->output, $text);
  }

  /**
   * Flush any buffered output so it reaches the terminal immediately.
   *
   * A frame written without a trailing newline can sit in the stream buffer;
   * flushing makes each animation frame appear the moment it is written.
   */
  public function flush(): void {
    fflush($this->output);
  }

  /**
   * Whether the output stream is an interactive terminal.
   *
   * A redirected or piped stream is not a TTY, where cursor and colour control
   * sequences have no effect.
   *
   * @return bool
   *   TRUE when the output is a TTY.
   */
  public function isOutputTty(): bool {
    return stream_isatty($this->output);
  }

  /**
   * Clear the screen and write a frame.
   *
   * @param string $frame
   *   The frame.
   */
  public function render(string $frame): void {
    if ($this->background === NULL) {
      $this->write(TerminalControl::clear() . $frame);

      return;
    }

    // Open the wash before the clear so the erase fills the screen with it,
    // then wash the frame so its gaps and padding keep the background too.
    $open = Ansi::ESC . '[' . $this->background . 'm';
    $this->write($open . TerminalControl::clear() . Ansi::wash($frame, $this->background) . Ansi::ESC . '[0m');
  }

  /**
   * Clear the screen.
   */
  public function clear(): void {
    $this->write(TerminalControl::clear());
  }

  /**
   * Enter the full-screen raw-input mode.
   *
   * @param string|null $background
   *   A background SGR to wash each rendered frame with, or NULL to keep the
   *   terminal's own background.
   */
  public function setup(?string $background = NULL): void {
    // @codeCoverageIgnoreStart
    $this->background = $background;
    // Disable signal keys (-isig) so Ctrl-C arrives as an input byte rather
    // than raising SIGINT, which would kill the process before restore() could
    // leave the alternate screen and undo raw mode. stty sane restores them.
    $this->stty('-echo -icanon -isig');
    $this->write(TerminalControl::altScreenOn() . TerminalControl::hideCursor() . TerminalControl::mouseOn() . TerminalControl::pasteOn());
    // @codeCoverageIgnoreEnd
  }

  /**
   * Restore the terminal to its normal mode.
   */
  public function restore(): void {
    // @codeCoverageIgnoreStart
    // Reset any wash so the shell's own colours return with the main screen.
    $this->write(Ansi::ESC . '[0m' . TerminalControl::restore());
    $this->stty('sane');
    $this->background = NULL;
    // @codeCoverageIgnoreEnd
  }

  /**
   * Read raw bytes from the input.
   *
   * @param int $bytes
   *   The maximum number of bytes to read.
   *
   * @return string
   *   The bytes read.
   *
   * @phpstan-impure
   */
  public function read(int $bytes = 32): string {
    $data = fread($this->input, max(1, $bytes));

    return $data === FALSE ? '' : $data;
  }

  /**
   * Drop the input that has arrived and was not read.
   *
   * A program started on the same terminal would otherwise read it as its own.
   * Only a terminal's input is dropped, and not on Windows, where waiting input
   * cannot be told from none.
   *
   * A long paste arrives in parts, so reading goes on until the input has been
   * quiet for a moment. Input that never pauses is read for a limited time.
   */
  public function discard(): void {
    if ($this->isWindows() || !$this->isInputTty()) {
      return;
    }

    $end = $this->clock() + self::DISCARD_LIMIT_NS;

    while ($this->wait(self::DISCARD_QUIET_US)->isInputReady) {
      if ($this->read(1024) === '' || $this->clock() >= $end) {
        return;
      }
    }
  }

  /**
   * Wait up to a timeout for input, or for output on any of the streams.
   *
   * Polls the input and the streams with 1 stream_select() call. A signal such
   * as SIGWINCH interrupts the wait and reports nothing ready. On Windows input
   * is reported as ready and no stream is selected, so the caller falls back
   * to a blocking read instead of polling in a loop. An input that cannot be
   * selected is reported as ready too, and the streams are polled without
   * waiting.
   *
   * @param int $microseconds
   *   The longest time to wait, in microseconds.
   * @param array<array-key, resource> $streams
   *   Further streams to wait on for output.
   *
   * @return \DrevOps\PhpTui\Terminal\Wake
   *   Whether input is ready, and the streams with output to read.
   */
  public function wait(int $microseconds, array $streams = []): Wake {
    if ($this->isWindows()) {
      return new Wake(TRUE);
    }

    if (!$this->isInputSelectable()) {
      return new Wake(TRUE, $this->select($streams, 0));
    }

    $read = $streams;
    $read[] = $this->input;
    $ready = $this->select($read, max(0, $microseconds));
    // A stream holding data PHP has already read ends the call before the
    // descriptors are polled, so the input is polled alone.
    $input = in_array($this->input, $ready, TRUE) || ($ready !== [] && $this->select([$this->input], 0) !== []);

    return new Wake($input, array_filter($ready, fn($stream): bool => $stream !== $this->input));
  }

  /**
   * Wait up to a timeout for any of the streams to have something to read.
   *
   * @param array<array-key, resource> $streams
   *   The streams.
   * @param int $microseconds
   *   The longest time to wait, in microseconds.
   *
   * @return array<array-key, resource>
   *   The streams with something to read, keyed as given; empty when the wait
   *   timed out, was interrupted or had nothing to select on.
   */
  protected function select(array $streams, int $microseconds): array {
    if ($streams === []) {
      return [];
    }

    $write = [];
    $except = [];

    try {
      // An interrupted select raises a warning, which would be written over
      // the frame.
      $ready = @stream_select($streams, $write, $except, intdiv($microseconds, 1000000), $microseconds % 1000000);
    }
    catch (\ValueError) {
      // Streams with no descriptor, such as in-memory ones, are dropped from
      // the select, and none left raises.
      return [];
    }

    return is_int($ready) && $ready > 0 ? $streams : [];
  }

  /**
   * Whether the input has a descriptor stream_select() can wait on.
   *
   * @return bool
   *   FALSE for a stream such as an in-memory one.
   */
  protected function isInputSelectable(): bool {
    if ($this->isInputSelectable === NULL) {
      $read = [$this->input];
      $write = [];
      $except = [];

      try {
        @stream_select($read, $write, $except, 0, 0);
        $this->isInputSelectable = TRUE;
      }
      catch (\ValueError) {
        $this->isInputSelectable = FALSE;
      }
    }

    return $this->isInputSelectable;
  }

  /**
   * Start listening for SIGWINCH.
   *
   * While listening, remeasure() re-reads the size only after the terminal was
   * resized. Does nothing where pcntl signals are unavailable; remeasure() then
   * re-reads the size on every call.
   */
  public function watchResize(): void {
    if ($this->isWatching || !$this->isSignalAvailable()) {
      return;
    }

    // The size may have changed before the handler was installed, so the
    // first remeasure() always probes.
    $this->isSignalled = TRUE;
    $this->isWatching = TRUE;

    $this->isAsyncSignalsOn = pcntl_async_signals(TRUE);
    $this->resizeHandler = pcntl_signal_get_handler(SIGWINCH);
    pcntl_signal(SIGWINCH, function (): void {
      $this->isSignalled = TRUE;
    });
  }

  /**
   * Stop listening for SIGWINCH and restore the previous signal handling.
   */
  public function unwatchResize(): void {
    if (!$this->isWatching) {
      return;
    }

    pcntl_signal(SIGWINCH, $this->resizeHandler);
    pcntl_async_signals($this->isAsyncSignalsOn);

    $this->isWatching = FALSE;
  }

  /**
   * Whether SIGWINCH can be listened for on this platform.
   *
   * @return bool
   *   TRUE when the pcntl extension provides signal handling and SIGWINCH.
   */
  protected function isSignalAvailable(): bool {
    return function_exists('pcntl_signal') && function_exists('pcntl_signal_get_handler') && function_exists('pcntl_async_signals') && defined('SIGWINCH');
  }

  /**
   * Whether the process can be suspended to the shell.
   *
   * Suspending needs job control: pcntl and posix signal handling, and an
   * input stream that is a terminal the shell can hand back.
   *
   * @return bool
   *   TRUE when suspend() can stop the process.
   */
  public function isSuspendable(): bool {
    return $this->isSignalAvailable() && function_exists('posix_kill') && function_exists('posix_getpid') && defined('SIGTSTP') && defined('SIGCONT') && $this->isInputTty();
  }

  /**
   * Whether the input stream is an interactive terminal.
   *
   * @return bool
   *   TRUE when the input is a TTY.
   */
  protected function isInputTty(): bool {
    return stream_isatty($this->input);
  }

  /**
   * Stop the process and hand the terminal to the shell, as Ctrl-Z does.
   *
   * Returns once the shell continues the process, in the foreground or in the
   * background; reclaim() distinguishes the 2. The terminal modes are not
   * touched, so restore() them first to give the shell a usable prompt. Does
   * nothing where the process cannot be suspended.
   */
  public function suspend(): void {
    if (!$this->isSuspendable()) {
      return;
    }

    if (!$this->isSuspended) {
      $this->isContinueAsyncSignalsOn = pcntl_async_signals(TRUE);
      $this->continueHandler = pcntl_signal_get_handler(SIGCONT);
      pcntl_signal(SIGCONT, function (): void {
        $this->isContinued = TRUE;
      });
      $this->isSuspended = TRUE;
    }

    $this->raise(SIGTSTP);

    // The process runs again only once it was continued.
    $this->isContinued = TRUE;
  }

  /**
   * Take the terminal back once the shell returns it after suspend().
   *
   * Probes the process state at once after a SIGCONT, and otherwise at most
   * once a second. The shell's `fg` sends no SIGCONT to a job that is already
   * running, so the timed probe is what finds it. Back in the foreground, the
   * SIGCONT handling in place before suspend() is restored.
   *
   * @return bool
   *   TRUE when the process is in the foreground again or was never suspended,
   *   FALSE while it runs in the background.
   */
  public function reclaim(): bool {
    if (!$this->isSuspended) {
      return TRUE;
    }

    $now = $this->clock();

    if (!$this->isContinued && $now - $this->probed < self::RECLAIM_INTERVAL_NS) {
      return FALSE;
    }

    $this->isContinued = FALSE;
    $this->probed = $now;

    if (!self::reportsForeground($this->run('ps -o stat= -p ' . getmypid() . ' 2>/dev/null'))) {
      return FALSE;
    }

    pcntl_signal(SIGCONT, $this->continueHandler);
    pcntl_async_signals($this->isContinueAsyncSignalsOn);
    $this->isSuspended = FALSE;

    return TRUE;
  }

  /**
   * Whether a `ps -o stat=` reply places the process in the foreground.
   *
   * A "+" in the state marks the foreground process group of the terminal.
   *
   * @param string|null $output
   *   The command output, or NULL when the command produced none.
   *
   * @return bool
   *   TRUE when the state carries "+", or when there is no state to read, so a
   *   failed probe never leaves a session detached.
   */
  public static function reportsForeground(?string $output): bool {
    if (!is_string($output) || trim($output) === '') {
      return TRUE;
    }

    return str_contains($output, '+');
  }

  /**
   * Wait up to a timeout for output on any of the streams, ignoring the input.
   *
   * A process in the background must not wait on the input it no longer
   * holds. A signal such as SIGCONT cuts the wait short.
   *
   * @param int $microseconds
   *   The longest time to wait, in microseconds.
   * @param array<array-key, resource> $streams
   *   The streams to wait on for output.
   *
   * @return array<array-key, resource>
   *   The streams with output to read, keyed as given.
   */
  public function idle(int $microseconds, array $streams = []): array {
    $microseconds = max(0, $microseconds);

    if ($streams === []) {
      usleep($microseconds);

      return [];
    }

    return $this->select($streams, $microseconds);
  }

  /**
   * A monotonic clock reading.
   *
   * @return int
   *   The reading, in nanoseconds.
   */
  protected function clock(): int {
    return (int) hrtime(TRUE);
  }

  /**
   * Send a signal to this process.
   *
   * @param int $signal
   *   The signal number.
   */
  protected function raise(int $signal): void {
    // @codeCoverageIgnoreStart
    posix_kill(posix_getpid(), $signal);
    // @codeCoverageIgnoreEnd
  }

  /**
   * Re-read the terminal size.
   *
   * While watchResize() is listening, the size is re-probed only after a
   * SIGWINCH; otherwise it is re-probed on every call.
   *
   * @return bool
   *   TRUE when the columns or the rows changed.
   */
  public function remeasure(): bool {
    if ($this->isWatching && !$this->isSignalled) {
      return FALSE;
    }

    $this->isSignalled = FALSE;
    $before = [$this->columns(), $this->rows()];
    $this->size = NULL;

    return [$this->columns(), $this->rows()] !== $before;
  }

  /**
   * The terminal rows.
   *
   * A LINES environment override wins; otherwise the size is probed from the
   * terminal once per instance, falling back to the classic 24 rows.
   *
   * @return int
   *   The number of rows available for rendering.
   */
  public function rows(): int {
    return $this->envDimension('LINES') ?? $this->size()[1];
  }

  /**
   * The terminal columns.
   *
   * A COLUMNS environment override wins; otherwise the size is probed from the
   * terminal once per instance, falling back to the classic 80 columns.
   *
   * @return int
   *   The number of columns available for rendering.
   */
  public function columns(): int {
    return $this->envDimension('COLUMNS') ?? $this->size()[0];
  }

  /**
   * A positive integer dimension from the environment, or NULL when unset.
   *
   * @param string $name
   *   The variable name (COLUMNS or LINES).
   *
   * @return int|null
   *   The dimension, or NULL when the variable is unset or not a positive
   *   integer.
   */
  protected function envDimension(string $name): ?int {
    $value = getenv($name);

    if (!is_string($value) || !ctype_digit(trim($value))) {
      return NULL;
    }

    $dimension = (int) trim($value);

    return $dimension > 0 ? $dimension : NULL;
  }

  /**
   * The probed [columns, rows], detected once and cached for the instance.
   *
   * @return array{int,int}
   *   The columns and rows, with the 80x24 fallback where probing failed.
   */
  protected function size(): array {
    return $this->size ??= $this->detectSize() ?? [self::FALLBACK_COLUMNS, self::FALLBACK_ROWS];
  }

  /**
   * Probe the terminal size from the platform's console tooling.
   *
   * @return array{int,int}|null
   *   The [columns, rows], or NULL when nothing reported a size (no TTY, or
   *   the tooling is unavailable).
   */
  protected function detectSize(): ?array {
    if ($this->isWindows()) {
      return self::sizeFromModeCon($this->run('mode CON'));
    }

    return self::sizeFromStty($this->run('stty size 2>/dev/null'));
  }

  /**
   * Whether the platform is Windows, where `stty` gives way to `mode CON`.
   *
   * @return bool
   *   TRUE on Windows.
   */
  protected function isWindows(): bool {
    return DIRECTORY_SEPARATOR === '\\';
  }

  /**
   * Parse a `stty size` reply ("rows columns") into [columns, rows].
   *
   * @param string|null $output
   *   The command output, or NULL when the command produced none.
   *
   * @return array{int,int}|null
   *   The [columns, rows], or NULL when the output is not a size reply.
   */
  public static function sizeFromStty(?string $output): ?array {
    if (!is_string($output) || preg_match('/^\s*(\d+)\s+(\d+)\s*$/', $output, $matches) !== 1) {
      return NULL;
    }

    return [(int) $matches[2], (int) $matches[1]];
  }

  /**
   * Parse a `mode CON` report into [columns, rows].
   *
   * The report labels are localized, so the parse anchors on the dashed rule
   * and reads the first 2 numbers after it - lines first, then columns.
   *
   * @param string|null $output
   *   The command output, or NULL when the command produced none.
   *
   * @return array{int,int}|null
   *   The [columns, rows], or NULL when the output is not a console report.
   */
  public static function sizeFromModeCon(?string $output): ?array {
    if (!is_string($output) || preg_match('/-+\r?\n\D*(\d+)\D*\r?\n\D*(\d+)/', $output, $matches) !== 1) {
      return NULL;
    }

    return [(int) $matches[2], (int) $matches[1]];
  }

  /**
   * Run a console command and capture its output.
   *
   * A separate method, so tests can return canned probe replies.
   *
   * @param string $command
   *   The command line.
   *
   * @return string|null
   *   The command's output, or NULL when it produced none.
   */
  protected function run(string $command): ?string {
    // @codeCoverageIgnoreStart
    $output = shell_exec($command);

    return is_string($output) ? $output : NULL;
    // @codeCoverageIgnoreEnd
  }

  /**
   * Query the terminal background colour via OSC 11.
   *
   * Writes the query and polls for the reply with stream_select() so a terminal
   * that never answers cannot block, and so a no-reply probe never issues the
   * zero-byte read that would latch EOF on the shared input stream. Leaves the
   * terminal on the main screen.
   *
   * @return string|null
   *   The raw reply bytes, or NULL when the input is not a TTY or no reply
   *   arrived.
   */
  public function queryBackground(): ?string {
    if (!$this->isInputTty()) {
      return NULL;
    }

    // @codeCoverageIgnoreStart
    $this->stty('-echo -icanon');
    $response = '';

    try {
      $this->write(TerminalControl::queryBackground());
      $this->flush();

      for ($poll = 0; $poll < self::QUERY_POLLS; $poll++) {
        $read = [$this->input];
        $write = [];
        $except = [];
        $ready = stream_select($read, $write, $except, 0, self::QUERY_POLL_INTERVAL_US);

        if ($ready === FALSE || $ready < 1) {
          if ($response !== '') {
            break;
          }

          continue;
        }

        $chunk = fread($this->input, 64);

        if (!is_string($chunk)) {
          continue;
        }

        if ($chunk === '') {
          continue;
        }

        $response .= $chunk;

        if (str_contains($response, "\007") || str_contains($response, Ansi::ESC . '\\')) {
          break;
        }
      }
    }
    finally {
      $this->stty('sane');
    }

    return $response === '' ? NULL : $response;
    // @codeCoverageIgnoreEnd
  }

  /**
   * Detect whether the environment advertises a Unicode-capable locale.
   *
   * The first set of LC_ALL, LC_CTYPE or LANG decides, and a "UTF" locale
   * enables Unicode. An unset locale falls back to ASCII.
   *
   * @return bool
   *   TRUE when a UTF locale is advertised.
   */
  public static function detectUnicode(): bool {
    foreach (['LC_ALL', 'LC_CTYPE', 'LANG'] as $var) {
      $value = getenv($var);

      if (is_string($value) && $value !== '') {
        return stripos($value, 'utf') !== FALSE;
      }
    }

    return FALSE;
  }

  /**
   * Detect whether the environment supports ANSI colour.
   *
   * Honours the NO_COLOR convention and the "dumb" terminal.
   *
   * @return bool
   *   TRUE unless NO_COLOR is set to a non-empty value or TERM is "dumb".
   */
  public static function detectColor(): bool {
    $no_color = getenv('NO_COLOR');

    // The NO_COLOR convention treats an empty value as unset.
    if (is_string($no_color) && $no_color !== '') {
      return FALSE;
    }

    return getenv('TERM') !== 'dumb';
  }

  /**
   * Detect the colour mode that best matches the terminal background.
   *
   * Resolves in order: the OSC 11 background reply (when one was captured),
   * then the COLORFGBG environment variable, then a dark default.
   *
   * @param string|null $osc_response
   *   The raw OSC 11 reply bytes, or NULL when the terminal was not queried or
   *   did not answer.
   *
   * @return \DrevOps\PhpTui\Theme\Mode
   *   The detected mode.
   */
  public static function detectMode(?string $osc_response = NULL): Mode {
    if (is_string($osc_response)) {
      $mode = self::modeFromOsc($osc_response);

      if ($mode instanceof Mode) {
        return $mode;
      }
    }

    return self::modeFromColorFgBg() ?? Mode::Dark;
  }

  /**
   * Derive the colour mode from an OSC 11 background-colour reply.
   *
   * A terminal answers with a payload such as "rgb:rrrr/gggg/bbbb" whose 3
   * channels each carry 1 to 4 hex digits (an "rgba:" prefix is also seen).
   * The background's relative luminance selects the mode.
   *
   * @param string $response
   *   The raw reply bytes.
   *
   * @return \DrevOps\PhpTui\Theme\Mode|null
   *   The mode, or NULL when the reply holds no parseable colour.
   */
  protected static function modeFromOsc(string $response): ?Mode {
    if (preg_match('#rgba?:([0-9a-f]{1,4})/([0-9a-f]{1,4})/([0-9a-f]{1,4})#i', $response, $matches) !== 1) {
      return NULL;
    }

    $is_dark = self::luminanceIsDark(self::channel($matches[1]), self::channel($matches[2]), self::channel($matches[3]));

    return $is_dark ? Mode::Dark : Mode::Light;
  }

  /**
   * Scale a 1-4 hex-digit colour channel to the 0-255 range.
   *
   * @param string $hex
   *   The channel as 1 to 4 hexadecimal digits.
   *
   * @return int
   *   The channel value, 0-255.
   */
  protected static function channel(string $hex): int {
    $max = (2 ** (4 * strlen($hex))) - 1;

    return (int) round((int) hexdec($hex) / $max * 255);
  }

  /**
   * Whether an RGB colour reads as a dark background.
   *
   * Uses the Rec. 709 relative-luminance coefficients; a colour below the
   * midpoint of the range is dark.
   *
   * @param int $r
   *   Red, 0-255.
   * @param int $g
   *   Green, 0-255.
   * @param int $b
   *   Blue, 0-255.
   *
   * @return bool
   *   TRUE when the colour is dark.
   */
  protected static function luminanceIsDark(int $r, int $g, int $b): bool {
    return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) < 128;
  }

  /**
   * Derive the colour mode from the COLORFGBG environment variable.
   *
   * Some terminals export "fg;bg" (or "fg;decoration;bg") as palette indices.
   * The background is the last field; indices 0-6 and 8 are the dark half of
   * the standard 16-colour palette, the rest light.
   *
   * @return \DrevOps\PhpTui\Theme\Mode|null
   *   The mode, or NULL when COLORFGBG is unset or its background is not a
   *   palette index.
   */
  protected static function modeFromColorFgBg(): ?Mode {
    $value = getenv('COLORFGBG');

    if (!is_string($value) || $value === '') {
      return NULL;
    }

    $parts = explode(';', $value);
    $background = end($parts);

    if (!ctype_digit($background)) {
      return NULL;
    }

    return in_array((int) $background, [0, 1, 2, 3, 4, 5, 6, 8], TRUE) ? Mode::Dark : Mode::Light;
  }

  /**
   * Run stty with the given arguments.
   *
   * @param string $args
   *   The stty arguments.
   */
  protected function stty(string $args): void {
    // @codeCoverageIgnoreStart
    exec('stty ' . $args . ' 2>/dev/null');
    // @codeCoverageIgnoreEnd
  }

}

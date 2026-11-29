<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Testing;

use DrevOps\PhpTui\Answers\Answers;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Handler\Context;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyMap;
use DrevOps\PhpTui\Screen\Collector;
use DrevOps\PhpTui\Screen\ExternalEditor;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Screen\Streams;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Terminal\TerminalControl;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\Mode;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Theme\ThemeManager;
use DrevOps\PhpTui\Tui;

/**
 * Drives a screen from scripted keystrokes, and hands back what it drew.
 *
 * The screen-native companion to {@see \DrevOps\PhpTui\Testing\TuiTester}: it
 * feeds keystrokes through a scripted terminal's read() and runs the real
 * session loop, so a consumer can assert on the answers and on every frame that
 * reached the terminal - without a real TTY. Keystrokes are raw byte strings
 * (a typed word is one) and/or Key objects, which are encoded to the bytes a
 * terminal would emit for them.
 *
 * The display defaults are fixed rather than detected - no colour, glyphs on, a
 * dark palette, a terminal of a stated size - so a frame reads the same on
 * every machine that runs the test.
 *
 * @code
 * $tester = new ScreenTester($form->root());
 * $answers = $tester->run(Key::named(KeyName::Enter), 'Ada', Key::named(KeyName::Enter));
 * $this->assertSame('Ada', $answers->value('courier'));
 * @endcode
 *
 * @package DrevOps\PhpTui\Testing
 */
final class ScreenTester {

  /**
   * The message thrown when a result is read before run() was called.
   */
  protected const string NOT_RUN = 'Call run() before reading the results.';

  /**
   * The display options used where nothing else states one.
   *
   * @var array<string,mixed>
   */
  protected const array DEFAULTS = ['color' => FALSE, 'unicode' => TRUE, 'mode' => Mode::Dark];

  /**
   * The theme display options stated on the tester.
   *
   * @var array<string,mixed>
   */
  protected array $options = [];

  /**
   * The facade the screen is configured on, when the tester was built from one.
   */
  protected ?Tui $tui = NULL;

  /**
   * The theme the blocks draw through, once one is given.
   */
  protected ?ThemeInterface $theme = NULL;

  /**
   * The name of the theme to build, when one was named rather than given.
   *
   * A named theme is built in controller() rather than here, so the options
   * and column count it reads are the ones the tester ends up configured with
   * whatever order the fluent calls were made in.
   */
  protected string $themeName = '';

  /**
   * The bindings the screen answers to, once some are given.
   */
  protected ?KeyMap $keys = NULL;

  /**
   * What resolves the answers the form opens on, once one is given.
   */
  protected ?Collector $collector = NULL;

  /**
   * The run the session belongs to.
   */
  protected Context $context;

  /**
   * Values supplied for the fields, keyed by field id.
   *
   * @var array<string,mixed>
   */
  protected array $supplied = [];

  /**
   * The layout the screen is arranged by.
   */
  protected string $layout = 'default';

  /**
   * The frame drawn around every region at once.
   */
  protected Border $border = Border::None;

  /**
   * Whether the screen is cleared as the session ends.
   */
  protected bool $clearOnExit = TRUE;

  /**
   * Whether the keys that apply right now are advertised at all.
   */
  protected bool $footer = TRUE;

  /**
   * What is shown before the form, dismissed by any key.
   */
  protected string $banner = '';

  /**
   * The version shown under that banner.
   */
  protected string $version = '';

  /**
   * What hands a passage of text to an editor of the reader's own.
   */
  protected ?ExternalEditor $externalEditor = NULL;

  /**
   * What runs each time the session's wait for a key times out.
   *
   * NULL when the session is not live.
   *
   * @var (\Closure(int, \DrevOps\PhpTui\Screen\Size): void)|null
   */
  protected ?\Closure $tick = NULL;

  /**
   * What chooses the hints the footer advertises, given the default ones.
   *
   * NULL advertises the default hints.
   *
   * @var (\Closure(list<\DrevOps\PhpTui\Input\Hint>): list<\DrevOps\PhpTui\Input\Hint>)|null
   */
  protected ?\Closure $hints = NULL;

  /**
   * The milliseconds a live session waits for a key before it ticks.
   */
  protected int $interval = ScreenController::INTERVAL;

  /**
   * What decides whether the quit key ends the session, or NULL to not ask.
   *
   * @var (\Closure(\DrevOps\PhpTui\Answers\Answers, \DrevOps\PhpTui\Screen\Session): bool)|null
   */
  protected ?\Closure $confirmQuit = NULL;

  /**
   * The streams the session wakes on beside the keyboard.
   */
  protected Streams $streams;

  /**
   * The reported terminal height.
   */
  protected int $rows = 24;

  /**
   * The reported terminal width.
   */
  protected int $cols = 80;

  /**
   * The terminal the last run() drove, or NULL before the first run.
   */
  protected ?BufferedTerminal $terminal = NULL;

  /**
   * The answers the last run() collected, or NULL when it ended another way.
   */
  protected ?Answers $answers = NULL;

  /**
   * Construct a tester for a panel.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel the screen starts in: the tree a form declares.
   */
  public function __construct(protected Panel $panel) {
    $this->context = new Context();
    $this->streams = new Streams();
  }

  /**
   * Construct a tester for the screen a configured facade draws.
   *
   * The session is built by the facade, as interact() builds it: the facade's
   * panel, layout, placed blocks, keys, live tick, watched streams, footer,
   * screen clearing, handlers, fixups, theme and display options. The facade is
   * read at each run(), so a setting made on it afterwards still applies.
   *
   * The tester keeps the terminal size, the scripted keystrokes, the theme and
   * display options stated on it, the banner, the supplied values and the
   * external editor. A display switch the facade leaves to detection takes the
   * tester's fixed default instead, so a frame reads the same everywhere.
   *
   * @code
   * $tui = (new Tui($form))->layout('market')->live($tick, 500)->fullscreen();
   * $tester = ScreenTester::fromTui($tui)->rows(30)->cols(100);
   * $tester->run(new Tick());
   * @endcode
   *
   * @param \DrevOps\PhpTui\Tui $tui
   *   The facade.
   *
   * @return self
   *   The tester.
   */
  public static function fromTui(Tui $tui): self {
    $tester = new self($tui->root());
    $tester->tui = $tui;

    return $tester;
  }

  /**
   * Set the theme the blocks draw through.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface|string $theme
   *   The theme instance or name.
   *
   * @return $this
   *   The tester.
   */
  public function theme(ThemeInterface|string $theme): self {
    if ($theme instanceof ThemeInterface) {
      $this->theme = $theme;
      $this->themeName = '';

      return $this;
    }

    $this->theme = NULL;
    $this->themeName = $theme;

    return $this;
  }

  /**
   * Merge theme display options over the facade's and the fixed defaults.
   *
   * @param array<string,mixed> $options
   *   The options (e.g. "color", "unicode", "mode").
   *
   * @return $this
   *   The tester.
   */
  public function options(array $options): self {
    $this->options = $options + $this->options;

    return $this;
  }

  /**
   * Set the bindings the screen answers to.
   *
   * @param \DrevOps\PhpTui\Input\KeyMap $keys
   *   The bindings.
   *
   * @return $this
   *   The tester.
   *
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function keys(KeyMap $keys): self {
    $this->assertOwnSetting(__FUNCTION__);

    $this->keys = $keys;

    return $this;
  }

  /**
   * Set what resolves the answers the form opens on.
   *
   * @param \DrevOps\PhpTui\Screen\Collector $collector
   *   The collector, carrying whatever behaviour is reused across forms and
   *   whatever rules apply once the answers have settled.
   *
   * @return $this
   *   The tester.
   *
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function collector(Collector $collector): self {
    $this->assertOwnSetting(__FUNCTION__);

    $this->collector = $collector;

    return $this;
  }

  /**
   * Set the run the session belongs to.
   *
   * @param \DrevOps\PhpTui\Handler\Context $context
   *   The context.
   *
   * @return $this
   *   The tester.
   *
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function context(Context $context): self {
    $this->assertOwnSetting(__FUNCTION__);

    $this->context = $context;

    return $this;
  }

  /**
   * Supply values for the fields, as a caller of the form would.
   *
   * @param array<string,mixed> $supplied
   *   The values, keyed by field id.
   *
   * @return $this
   *   The tester.
   */
  public function supplied(array $supplied): self {
    $this->supplied = $supplied;

    return $this;
  }

  /**
   * Set the layout the screen is arranged by.
   *
   * @param string $layout
   *   The layout name or class.
   *
   * @return $this
   *   The tester.
   *
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function layout(string $layout): self {
    $this->assertOwnSetting(__FUNCTION__);

    $this->layout = $layout;

    return $this;
  }

  /**
   * Set the frame drawn around every region at once.
   *
   * @param \DrevOps\PhpTui\Theme\Border $border
   *   The border.
   *
   * @return $this
   *   The tester.
   *
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function border(Border $border): self {
    $this->assertOwnSetting(__FUNCTION__);

    $this->border = $border;

    return $this;
  }

  /**
   * Set whether the screen is cleared as the session ends.
   *
   * @param bool $clear
   *   Whether it is cleared.
   *
   * @return $this
   *   The tester.
   *
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function clearOnExit(bool $clear): self {
    $this->assertOwnSetting(__FUNCTION__);

    $this->clearOnExit = $clear;

    return $this;
  }

  /**
   * Set whether the keys that apply right now are advertised at all.
   *
   * @param bool $show
   *   Whether they are.
   *
   * @return $this
   *   The tester.
   *
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function footer(bool $show): self {
    $this->assertOwnSetting(__FUNCTION__);

    $this->footer = $show;

    return $this;
  }

  /**
   * Set what chooses the hints the footer advertises.
   *
   * @param \Closure(list<\DrevOps\PhpTui\Input\Hint>): list<\DrevOps\PhpTui\Input\Hint> $hints
   *   The provider, given the default hints.
   *
   * @return $this
   *   The tester.
   */
  public function hints(\Closure $hints): self {
    $this->hints = $hints;

    return $this;
  }

  /**
   * Set what is shown before the form, dismissed by any key.
   *
   * @param string $banner
   *   The banner.
   * @param string $version
   *   The version shown under it.
   *
   * @return $this
   *   The tester.
   */
  public function banner(string $banner, string $version = ''): self {
    $this->banner = $banner;
    $this->version = $version;

    return $this;
  }

  /**
   * Set what hands a passage of text to an editor of the reader's own.
   *
   * @param \DrevOps\PhpTui\Screen\ExternalEditor $editor
   *   The editor service, so a test can answer for one without launching a
   *   program or depending on the environment naming one.
   *
   * @return $this
   *   The tester.
   */
  public function externalEditor(ExternalEditor $editor): self {
    $this->externalEditor = $editor;

    return $this;
  }

  /**
   * Ask before the quit key ends the session.
   *
   * @param \Closure(\DrevOps\PhpTui\Answers\Answers, \DrevOps\PhpTui\Screen\Session): bool $ask
   *   What decides: TRUE leaves, FALSE stays.
   *
   * @return $this
   *   The tester.
   */
  public function confirmQuit(\Closure $ask): self {
    $this->confirmQuit = $ask;

    return $this;
  }

  /**
   * Make the session live: run a tick at each scripted timeout.
   *
   * A {@see \DrevOps\PhpTui\Testing\Tick} in the script is where a wait for a
   * key times out, and a {@see \DrevOps\PhpTui\Testing\Resize} is where the
   * terminal changes size.
   *
   * @param \Closure(int, \DrevOps\PhpTui\Screen\Size): void $tick
   *   What runs on each timeout, given the number of ticks so far.
   * @param int $interval
   *   The milliseconds a real terminal would wait, at least 1.
   *
   * @return $this
   *   The tester.
   *
   * @throws \InvalidArgumentException
   *   When the interval is below 1 millisecond.
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function live(\Closure $tick, int $interval = ScreenController::INTERVAL): self {
    $this->assertOwnSetting(__FUNCTION__);

    $this->tick = $tick;
    $this->interval = ScreenController::validInterval($interval);

    return $this;
  }

  /**
   * Wake the session when a stream has output, and run a callback for it.
   *
   * The scripted terminal polls the stream for real before each scripted item,
   * so writing to the other end of a socket pair wakes the session there.
   *
   * @param mixed $stream
   *   An open stream resource.
   * @param \Closure(resource): void $callback
   *   What runs when the stream has output, given the stream to read from.
   *
   * @return $this
   *   The tester.
   *
   * @throws \InvalidArgumentException
   *   When the stream is not an open stream resource.
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function watch(mixed $stream, \Closure $callback): self {
    $this->assertOwnSetting(__FUNCTION__);

    $this->streams->watch($stream, $callback);

    return $this;
  }

  /**
   * Stop waking the session on a stream.
   *
   * @param mixed $stream
   *   The stream, open or already closed.
   *
   * @return $this
   *   The tester.
   *
   * @throws \InvalidArgumentException
   *   When the value is not a resource at all.
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function unwatch(mixed $stream): self {
    $this->assertOwnSetting(__FUNCTION__);

    $this->streams->unwatch($stream);

    return $this;
  }

  /**
   * Set the reported terminal height.
   *
   * @param int $rows
   *   The number of rows.
   *
   * @return $this
   *   The tester.
   */
  public function rows(int $rows): self {
    $this->rows = $rows;

    return $this;
  }

  /**
   * Set the reported terminal width.
   *
   * @param int $cols
   *   The number of columns, at least 1.
   *
   * @return $this
   *   The tester.
   *
   * @throws \InvalidArgumentException
   *   When the width is below one column, which no frame can be laid out to.
   */
  public function cols(int $cols): self {
    if ($cols < 1) {
      throw new \InvalidArgumentException('The terminal width must be at least 1 column.');
    }

    $this->cols = $cols;

    return $this;
  }

  /**
   * Run the session, feeding it the given scripted keystrokes.
   *
   * @param string|\DrevOps\PhpTui\Input\Key|\DrevOps\PhpTui\Testing\Tick|\DrevOps\PhpTui\Testing\Resize|\DrevOps\PhpTui\Testing\Background ...$items
   *   The scripted input: each item is either raw keystroke bytes (a string,
   *   e.g. "\n" or "Ada"), a Key, encoded to its canonical bytes, or a Tick,
   *   Resize or Background, passed to the terminal as they are.
   *
   * @return \DrevOps\PhpTui\Answers\Answers
   *   The collected answers.
   *
   * @throws \DrevOps\PhpTui\InterruptException
   *   When the scripted keys aborted the session.
   * @throws \DrevOps\PhpTui\CancelException
   *   When the scripted keys abandoned the form.
   */
  public function run(string|Key|Tick|Resize|Background ...$items): Answers {
    $keystrokes = [];

    foreach ($items as $item) {
      $keystrokes[] = $item instanceof Key ? KeyEncoder::encode($item) : $item;
    }

    $this->answers = NULL;
    $this->terminal = new BufferedTerminal($keystrokes, $this->rows, $this->cols);

    return $this->answers = $this->controller()->run($this->terminal);
  }

  /**
   * The answers the last run() collected.
   *
   * @return \DrevOps\PhpTui\Answers\Answers
   *   The answers.
   *
   * @throws \LogicException
   *   When run() has not been called, or ended without collecting any.
   */
  public function answers(): Answers {
    return $this->answers ?? throw new \LogicException(self::NOT_RUN);
  }

  /**
   * Everything the last run() wrote to the terminal.
   *
   * Readable after a session that ended by being abandoned or aborted, so what
   * was on screen at the time can still be asserted on.
   *
   * @return string
   *   The captured output, including ANSI escape sequences.
   *
   * @throws \LogicException
   *   When run() has not been called yet.
   */
  public function output(): string {
    return $this->terminal instanceof BufferedTerminal ? $this->terminal->output() : throw new \LogicException(self::NOT_RUN);
  }

  /**
   * The captured output with its ANSI escape sequences stripped.
   *
   * @return string
   *   The stripped output, convenient for substring assertions.
   *
   * @throws \LogicException
   *   When run() has not been called yet.
   */
  public function display(): string {
    return Ansi::strip($this->output());
  }

  /**
   * The frames the last run() drew, in the order they were drawn.
   *
   * @return list<string>
   *   The frames, each as it reached the terminal.
   *
   * @throws \LogicException
   *   When run() has not been called yet.
   */
  public function frames(): array {
    $frames = [];
    /** @var non-empty-string $clear */
    $clear = TerminalControl::clear();

    // Every frame is written behind a screen clear, which is what tells one
    // from the next; the clear that ends the session writes no frame at all.
    foreach (explode($clear, $this->output()) as $frame) {
      if ($frame !== '') {
        $frames[] = $frame;
      }
    }

    return $frames;
  }

  /**
   * One frame the last run() drew.
   *
   * @param int $index
   *   The frame, counted from the first; a negative index counts back from the
   *   last, so -1 is the frame the session ended on.
   *
   * @return string
   *   The frame, with its ANSI escape sequences stripped.
   *
   * @throws \LogicException
   *   When run() has not been called yet.
   * @throws \OutOfBoundsException
   *   When no frame was drawn at that index.
   */
  public function frame(int $index = -1): string {
    $frames = $this->frames();
    $at = $index < 0 ? count($frames) + $index : $index;

    if (!isset($frames[$at])) {
      throw new \OutOfBoundsException(sprintf('The session drew %d frames, so there is none at index %d.', count($frames), $index));
    }

    return Ansi::strip($frames[$at]);
  }

  /**
   * The controller the run drives.
   *
   * @return \DrevOps\PhpTui\Screen\ScreenController
   *   The controller.
   */
  protected function controller(): ScreenController {
    if ($this->tui instanceof Tui) {
      $options = $this->options + $this->tui->configuredOptions() + self::DEFAULTS;
      $width = Tui::frameWidth($options, $this->cols);

      return $this->tui->controller($options, $this->theme ?? $this->themeName, $this->banner, $this->version, '', $width, FALSE, $this->supplied, $this->externalEditor);
    }

    $options = $this->themeOptions();

    $controller = new ScreenController(
      $this->panel,
      // The same width resolution the facade applies, against the scripted
      // terminal's columns: the theme is what every width is read off, so it
      // is the one place a terminal's size is turned into a frame's.
      $this->theme ?? $this->buildTheme($options, $this->cols),
      $this->supplied,
      $this->keys,
      $this->collector,
      $this->context,
      $this->layout,
      $this->border,
      $this->clearOnExit,
      $this->footer,
      $this->banner,
      $this->version,
      $this->externalEditor,
    );

    // A given theme was built for a width of its own, so a resize keeps it.
    $controller->relayout(fn(int $columns): ThemeInterface => $this->theme ?? $this->buildTheme($options, $columns));

    if ($this->tick instanceof \Closure) {
      $controller->live($this->tick, $this->interval);
    }

    if ($this->hints instanceof \Closure) {
      $controller->hints($this->hints);
    }

    if ($this->confirmQuit instanceof \Closure) {
      $controller->confirmQuit($this->confirmQuit);
    }

    return $controller->streams($this->streams);
  }

  /**
   * Build the theme a name asked for, or the default when none was named.
   *
   * @param array<string,mixed> $options
   *   The resolved display options.
   * @param int $columns
   *   The terminal's columns.
   *
   * @return \DrevOps\PhpTui\Theme\ThemeInterface
   *   The theme, laid out to the frame width for that terminal.
   */
  protected function buildTheme(array $options, int $columns): ThemeInterface {
    $width = Tui::frameWidth($options, $columns);

    if ($this->themeName === '') {
      return new DefaultTheme($width, $options);
    }

    return ThemeManager::create($this->themeName, $width, $options);
  }

  /**
   * The display options the theme is built from.
   *
   * The frame's border is stated on the tester rather than among these, and a
   * theme that believes it is drawing a different one states the room inside a
   * frame that is not the one being drawn. Stating it here keeps the two in
   * step, and an option a consumer sets by hand still wins.
   *
   * @return array<string,mixed>
   *   The options.
   */
  protected function themeOptions(): array {
    return $this->options + self::DEFAULTS + ['border' => $this->border->value];
  }

  /**
   * Refuse a setting that a facade owns, when the tester was built from one.
   *
   * @param string $setter
   *   The setter that was called.
   *
   * @throws \LogicException
   *   When the tester was built from a facade.
   */
  protected function assertOwnSetting(string $setter): void {
    if ($this->tui instanceof Tui) {
      throw new \LogicException(sprintf('The Tui the tester was built from owns the setting %s() changes; configure the Tui instead.', $setter));
    }
  }

}

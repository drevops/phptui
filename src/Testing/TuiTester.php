<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Testing;

use DrevOps\PhpTui\Answers\Answers;
use DrevOps\PhpTui\Block\BlockInterface;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\CancelException;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\InterruptException;
use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Theme\Mode;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Tui;

/**
 * Drives a form's interactive panel TUI from scripted keystrokes.
 *
 * The form-level companion to {@see \DrevOps\PhpTui\Testing\FieldRunner}: it
 * feeds keystrokes through a scripted terminal's read() and runs the real
 * panel loop, so a consumer can assert on the collected answers and on what
 * was rendered - without a real TTY. Keystrokes are supplied as raw byte
 * strings (e.g. the output of a keystroke helper) and/or Key objects, which
 * are encoded to their canonical bytes.
 *
 * @code
 * $answers = (new TuiTester($form))->run('Ada', Key::named(KeyName::Enter));
 * $this->assertSame('Ada', $answers->value('name'));
 * @endcode
 *
 * @package DrevOps\PhpTui\Testing
 */
final class TuiTester {

  /**
   * The message thrown when a result is read before run() was called.
   */
  protected const string NOT_RUN = 'Call run() before reading the results.';

  /**
   * The facade wrapping the form under test.
   */
  protected Tui $tui;

  /**
   * The theme display options (color, unicode, mode) merged over the defaults.
   *
   * @var array<string,mixed>
   */
  protected array $options = ['color' => FALSE, 'unicode' => TRUE, 'mode' => Mode::Dark];

  /**
   * The theme name or class (empty selects the default theme).
   */
  protected string $theme = '';

  /**
   * The theme instance, when one was passed directly.
   */
  protected ?ThemeInterface $themeInstance = NULL;

  /**
   * The reported terminal height.
   */
  protected int $rows = 24;

  /**
   * The reported terminal width.
   */
  protected int $cols = 80;

  /**
   * The version stamped into the run context.
   */
  protected string $version = '';

  /**
   * The target directory (empty for the current working directory).
   */
  protected string $directory = '';

  /**
   * Whether discovery pre-fills the panels from an existing project.
   */
  protected bool $update = FALSE;

  /**
   * The answers collected by the last run(), or NULL before the first run.
   */
  protected ?Answers $answers = NULL;

  /**
   * The output captured by the last run().
   */
  protected string $output = '';

  /**
   * Whether the last run() ended via the cancel button.
   */
  protected bool $cancelled = FALSE;

  /**
   * Whether the last run() ended via the interrupt key (Ctrl-C).
   */
  protected bool $interrupted = FALSE;

  /**
   * Construct a tester for a form.
   *
   * @param \DrevOps\PhpTui\Builder\Form $form
   *   The form under test.
   * @param string[] $handler_namespaces
   *   Namespaces searched for per-field consumer classes.
   * @param string $env_prefix
   *   The env-variable prefix for per-question overrides.
   */
  public function __construct(Form $form, array $handler_namespaces = [], string $env_prefix = '') {
    $this->tui = new Tui($form, $handler_namespaces, $env_prefix);
  }

  /**
   * Set the theme the form is rendered with.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface|string $theme
   *   The theme instance, name or class.
   *
   * @return $this
   *   The tester.
   */
  public function theme(ThemeInterface|string $theme): self {
    if (is_string($theme)) {
      $this->theme = $theme;
      $this->themeInstance = NULL;
    }
    else {
      $this->themeInstance = $theme;
      $this->theme = '';
    }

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
   */
  public function layout(string $layout): self {
    $this->tui->layout($layout);

    return $this;
  }

  /**
   * Put a block of the consumer's own in one of the screen's regions.
   *
   * @param string $region
   *   The region name.
   * @param \DrevOps\PhpTui\Block\BlockInterface $block
   *   The block.
   * @param bool $tail
   *   Whether it packs from the end of the region's run rather than the start.
   *
   * @return $this
   *   The tester.
   */
  public function place(string $region, BlockInterface $block, bool $tail = FALSE): self {
    $this->tui->place($region, $block, $tail);

    return $this;
  }

  /**
   * Run one region's blocks across it rather than down it.
   *
   * @param string $region
   *   The region name.
   * @param \DrevOps\PhpTui\Screen\Axis $axis
   *   The direction its blocks run.
   *
   * @return $this
   *   The tester.
   */
  public function flow(string $region, Axis $axis): self {
    $this->tui->flow($region, $axis);

    return $this;
  }

  /**
   * Merge theme display options over the deterministic defaults.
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
   *   When the width is below one column - the value feeds fullscreen layout
   *   geometry, so a bogus width fails here rather than mid-render.
   */
  public function cols(int $cols): self {
    if ($cols < 1) {
      throw new \InvalidArgumentException('The terminal width must be at least 1 column.');
    }

    $this->cols = $cols;

    return $this;
  }

  /**
   * Set the version stamped into the run context.
   *
   * @param string $version
   *   The version.
   *
   * @return $this
   *   The tester.
   */
  public function version(string $version): self {
    $this->version = $version;

    return $this;
  }

  /**
   * Set the target directory.
   *
   * @param string $directory
   *   The target directory.
   *
   * @return $this
   *   The tester.
   */
  public function directory(string $directory): self {
    $this->directory = $directory;

    return $this;
  }

  /**
   * Enable update mode so discovery pre-fills the panels from the directory.
   *
   * @param bool $update
   *   Whether discovery runs against the target directory.
   *
   * @return $this
   *   The tester.
   */
  public function update(bool $update = TRUE): self {
    $this->update = $update;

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
   */
  public function live(\Closure $tick, int $interval = ScreenController::INTERVAL): self {
    $this->tui->live($tick, $interval);

    return $this;
  }

  /**
   * Run the form, feeding it the given scripted keystrokes.
   *
   * @param string|\DrevOps\PhpTui\Input\Key|\DrevOps\PhpTui\Testing\Tick|\DrevOps\PhpTui\Testing\Resize ...$items
   *   The scripted input: each item is either raw keystroke bytes (a string,
   *   e.g. "\n" or "Ada"), a Key (encoded to its canonical bytes), or a Tick
   *   or Resize, passed to the terminal as they are.
   *
   * @return \DrevOps\PhpTui\Answers\Answers
   *   The collected answers.
   */
  public function run(string|Key|Tick|Resize ...$items): Answers {
    $keystrokes = [];

    foreach ($items as $item) {
      $keystrokes[] = $item instanceof Key ? KeyEncoder::encode($item) : $item;
    }

    $terminal = new BufferedTerminal($keystrokes, $this->rows, $this->cols);

    // The same width resolution interact() applies, against the scripted
    // terminal's columns.
    $width = Tui::frameWidth($this->options, $this->cols);

    // A built theme is handed to the facade as it stands, so a tester passing
    // an instance still gets the key map, fixups, layout, border and banner the
    // facade wires for a named one.
    $controller = $this->tui->controller(
      $this->options,
      $this->themeInstance ?? $this->theme,
      '',
      $this->version,
      $this->directory,
      $width,
      $this->update
    );

    $this->cancelled = FALSE;
    $this->interrupted = FALSE;

    // A session that ends without a submit raises rather than returning, and a
    // test asserting on how a run ended is asking a question about it rather
    // than being surprised by it - so the ending is recorded and the answers as
    // they stood are handed back either way.
    try {
      $this->answers = $controller->run($terminal);
    }
    catch (CancelException) {
      $this->cancelled = TRUE;
      $this->answers = $controller->answers();
    }
    catch (InterruptException) {
      $this->interrupted = TRUE;
      $this->answers = $controller->answers();
    }
    finally {
      $this->output = $terminal->output();
    }

    return $this->answers;
  }

  /**
   * The answers collected by the last run().
   *
   * @return \DrevOps\PhpTui\Answers\Answers
   *   The answers.
   *
   * @throws \LogicException
   *   When run() has not been called yet.
   */
  public function answers(): Answers {
    return $this->answers ?? throw new \LogicException(self::NOT_RUN);
  }

  /**
   * The raw output captured by the last run().
   *
   * @return string
   *   The captured output, including ANSI escape sequences.
   *
   * @throws \LogicException
   *   When run() has not been called yet.
   */
  public function output(): string {
    // Reuse the run() guard.
    $this->answers();

    return $this->output;
  }

  /**
   * The captured output with ANSI escape sequences stripped.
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
   * Whether the last run() ended via the cancel button.
   *
   * @return bool
   *   TRUE when the user activated the cancel button.
   *
   * @throws \LogicException
   *   When run() has not been called yet.
   */
  public function isCancelled(): bool {
    // Reuse the run() guard.
    $this->answers();

    return $this->cancelled;
  }

  /**
   * Whether the last run() ended via the interrupt key (Ctrl-C).
   *
   * @return bool
   *   TRUE when the user aborted with the interrupt key.
   *
   * @throws \LogicException
   *   When run() has not been called yet.
   */
  public function isInterrupted(): bool {
    // Reuse the run() guard.
    $this->answers();

    return $this->interrupted;
  }

}

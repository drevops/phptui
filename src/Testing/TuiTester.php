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
use DrevOps\PhpTui\Screen\Layout\LayoutNameInterface;
use DrevOps\PhpTui\Screen\Layout\RegionNameInterface;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Theme\Mode;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Theme\ThemeNameInterface;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptionInterface;
use DrevOps\PhpTui\Theme\ThemeOptions;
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
 * // Go into the panel, open the field, type the answer, accept it.
 * $enter = Key::named(KeyName::Enter);
 * $answers = (new TuiTester($form))->run($enter, $enter, 'Ada', $enter);
 * $this->assertSame('Ada', $answers->value('name'));
 * @endcode
 *
 * @package DrevOps\PhpTui\Testing
 */
final class TuiTester {

  use ScriptedTerminalTrait;

  /**
   * The facade wrapping the form under test.
   */
  protected Tui $tui;

  /**
   * The theme display options, starting from the deterministic defaults.
   */
  protected ThemeOptions $options;

  /**
   * The theme name, when one was named; NULL selects the facade's theme.
   */
  protected ?ThemeNameInterface $themeName = NULL;

  /**
   * The theme class, when one was named instead of a theme name.
   */
  protected ?string $themeClass = NULL;

  /**
   * The theme instance, when one was passed directly.
   */
  protected ?ThemeInterface $theme = NULL;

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
  protected bool $isUpdate = FALSE;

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
  protected bool $isCancelled = FALSE;

  /**
   * Whether the last run() ended via the interrupt key (Ctrl-C).
   */
  protected bool $isInterrupted = FALSE;

  /**
   * Construct a tester for a form.
   *
   * @param \DrevOps\PhpTui\Builder\Form $form
   *   The form under test.
   * @param array<string> $handler_namespaces
   *   Namespaces searched for per-field consumer classes.
   * @param string $env_prefix
   *   The env-variable prefix for per-question overrides.
   */
  public function __construct(Form $form, array $handler_namespaces = [], string $env_prefix = '') {
    $this->tui = new Tui($form, $handler_namespaces, $env_prefix);
    $this->options = ThemeOptions::create()
      ->with(ThemeOption::Color, FALSE)
      ->with(ThemeOption::Unicode, TRUE)
      ->with(ThemeOption::Mode, Mode::Dark);
  }

  /**
   * Set the theme the form is rendered with.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface|\DrevOps\PhpTui\Theme\ThemeNameInterface|string $theme
   *   The theme instance, name or class.
   *
   * @return $this
   *   The tester.
   */
  public function theme(ThemeInterface|ThemeNameInterface|string $theme): static {
    $this->theme = $theme instanceof ThemeInterface ? $theme : NULL;
    $this->themeName = $theme instanceof ThemeNameInterface ? $theme : NULL;
    $this->themeClass = is_string($theme) ? $theme : NULL;

    return $this;
  }

  /**
   * Set the layout the screen is arranged by.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutNameInterface|string $layout
   *   The layout name or class.
   *
   * @return $this
   *   The tester.
   */
  public function layout(LayoutNameInterface|string $layout): static {
    $this->tui->layout($layout);

    return $this;
  }

  /**
   * Put a block of the consumer's own in one of the screen's regions.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\RegionNameInterface $region
   *   The region name.
   * @param \DrevOps\PhpTui\Block\BlockInterface $block
   *   The block.
   * @param bool $tail
   *   Whether it packs from the end of the region's run rather than the start.
   *
   * @return $this
   *   The tester.
   */
  public function place(RegionNameInterface $region, BlockInterface $block, bool $tail = FALSE): static {
    $this->tui->place($region, $block, $tail);

    return $this;
  }

  /**
   * Run one region's blocks across it rather than down it.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\RegionNameInterface $region
   *   The region name.
   * @param \DrevOps\PhpTui\Screen\Axis $axis
   *   The direction its blocks run.
   *
   * @return $this
   *   The tester.
   */
  public function flow(RegionNameInterface $region, Axis $axis): static {
    $this->tui->flow($region, $axis);

    return $this;
  }

  /**
   * Set a theme display option over the deterministic defaults.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeOptionInterface $option
   *   The option (e.g. ThemeOption::Color).
   * @param mixed $value
   *   The value.
   *
   * @return $this
   *   The tester.
   */
  public function option(ThemeOptionInterface $option, mixed $value): static {
    $this->options = $this->options->with($option, $value);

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
  public function version(string $version): static {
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
  public function directory(string $directory): static {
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
  public function update(bool $update = TRUE): static {
    $this->isUpdate = $update;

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
   * @throws \DrevOps\PhpTui\FormException
   *   When the interval is below 1 millisecond.
   */
  public function live(\Closure $tick, int $interval = ScreenController::INTERVAL): static {
    $this->tui->live($tick, $interval);

    return $this;
  }

  /**
   * Set what sizes content to the room the panel is drawn into.
   *
   * It runs before the first frame. In a live session or one watching a
   * stream, it runs again at each scripted
   * {@see \DrevOps\PhpTui\Testing\Resize} to a new size.
   *
   * @param \Closure(\DrevOps\PhpTui\Screen\Size): void $fit
   *   What runs, given the space the current panel is drawn into.
   *
   * @return $this
   *   The tester.
   */
  public function fit(\Closure $fit): static {
    $this->tui->fit($fit);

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
    $terminal = new BufferedTerminal($this->keystrokes($items), $this->columns, $this->rows);

    // The same width resolution interact() applies, against the scripted
    // terminal's columns.
    $width = Tui::frameWidth($this->options, $this->columns);

    // A built theme is handed to the facade as it stands, so a tester passing
    // an instance still gets the key map, fixups, layout, border and banner the
    // facade wires for a named one.
    $controller = $this->tui->controller(
      $this->options,
      $this->theme ?? $this->themeName ?? $this->themeClass,
      '',
      $this->version,
      $this->directory,
      $width,
      $this->isUpdate
    );

    $this->isCancelled = FALSE;
    $this->isInterrupted = FALSE;

    // A session that ends without a submit throws. The ending is recorded and
    // the answers as they stood are returned, so a test can assert on how a
    // run ended.
    try {
      $this->answers = $controller->run($terminal);
    }
    catch (CancelException) {
      $this->isCancelled = TRUE;
      $this->answers = $controller->answers();
    }
    catch (InterruptException) {
      $this->isInterrupted = TRUE;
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

    return $this->isCancelled;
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

    return $this->isInterrupted;
  }

}

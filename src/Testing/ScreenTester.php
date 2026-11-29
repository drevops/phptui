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
use DrevOps\PhpTui\Screen\Layout\LayoutName;
use DrevOps\PhpTui\Screen\Layout\LayoutNameInterface;
use DrevOps\PhpTui\Screen\Layout\RegionNameInterface;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Screen\Streams;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Terminal\TerminalControl;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\Mode;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Theme\ThemeManager;
use DrevOps\PhpTui\Theme\ThemeNameInterface;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptionInterface;
use DrevOps\PhpTui\Theme\ThemeOptions;
use DrevOps\PhpTui\Tui;

/**
 * Drives a screen from scripted keystrokes and returns what it drew.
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

  use ScriptedTerminalTrait;

  /**
   * The theme display options stated on the tester.
   */
  protected ThemeOptions $options;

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
  protected ?ThemeNameInterface $themeName = NULL;

  /**
   * The class of the theme to build, when a class was named instead.
   */
  protected ?string $themeClass = NULL;

  /**
   * The key bindings the screen uses, once some are given.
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
   * The layout name or class the screen is arranged by.
   */
  protected LayoutNameInterface|string $layout = LayoutName::Default;

  /**
   * The frame drawn around every region at once.
   */
  protected Border $border = Border::None;

  /**
   * Whether the screen is cleared as the session ends.
   */
  protected bool $isClearingOnExit = TRUE;

  /**
   * Whether the footer shows the keys that currently apply.
   */
  protected bool $isFooterShown = TRUE;

  /**
   * What is shown before the form, dismissed by any key.
   */
  protected string $banner = '';

  /**
   * The version shown under that banner.
   */
  protected string $version = '';

  /**
   * The service that opens text in the user's external editor.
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
   * What is given the room the panel is drawn into, before it is drawn.
   *
   * NULL when nothing sizes its content to the room.
   *
   * @var (\Closure(\DrevOps\PhpTui\Screen\Size): void)|null
   */
  protected ?\Closure $fit = NULL;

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
   * The terminal the last run() drove, or NULL before the first run.
   */
  protected ?BufferedTerminal $terminal = NULL;

  /**
   * The answers the last run() collected, or NULL when it ended another way.
   */
  protected ?Answers $answers = NULL;

  /**
   * The lines each region drew, 1 entry per frame the last run() drew.
   *
   * @var list<array<string,list<string>>>
   */
  protected array $regions = [];

  /**
   * Construct a tester for a panel.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel the screen starts in: the tree a form declares.
   */
  public function __construct(protected Panel $panel) {
    $this->context = new Context();
    $this->streams = new Streams();
    $this->options = new ThemeOptions();
  }

  /**
   * Construct a tester for the screen a configured facade draws.
   *
   * The session is built by the facade, as interact() builds it: the facade's
   * panel, layout, placed blocks, keys, live tick, watched streams, footer,
   * footer hints, quit confirmation, screen clearing, handlers, fixups, theme
   * and display options. The facade is read at each run(), so a setting made
   * on it afterwards still applies.
   *
   * The tester keeps the terminal size, the scripted keystrokes, the theme and
   * display options stated on it, the banner, the supplied values and the
   * external editor. A display switch the facade leaves to detection takes the
   * tester's fixed default instead, so a frame reads the same everywhere.
   *
   * @code
   * $tui = (new Tui($form))->layout(LayoutName::TwoColumn)->live($tick, 500)->fullscreen();
   * $tester = ScreenTester::fromTui($tui)->columns(100)->rows(30);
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
   * Set a theme display option over the facade's and the fixed defaults.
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
   * Set the key bindings the screen uses.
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
  public function keys(KeyMap $keys): static {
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
  public function collector(Collector $collector): static {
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
  public function context(Context $context): static {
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
  public function supplied(array $supplied): static {
    $this->supplied = $supplied;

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
   *
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function layout(LayoutNameInterface|string $layout): static {
    $this->assertOwnSetting(__FUNCTION__);

    $this->layout = $layout;

    return $this;
  }

  /**
   * Set the frame drawn around every region at once.
   *
   * @param \DrevOps\PhpTui\Theme\Border $style
   *   The border style.
   *
   * @return $this
   *   The tester.
   *
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function border(Border $style): static {
    $this->assertOwnSetting(__FUNCTION__);

    $this->border = $style;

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
  public function clearOnExit(bool $clear): static {
    $this->assertOwnSetting(__FUNCTION__);

    $this->isClearingOnExit = $clear;

    return $this;
  }

  /**
   * Set whether the footer shows the keys that currently apply.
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
  public function footer(bool $show): static {
    $this->assertOwnSetting(__FUNCTION__);

    $this->isFooterShown = $show;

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
   *
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function hints(\Closure $hints): static {
    $this->assertOwnSetting(__FUNCTION__);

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
  public function banner(string $banner, string $version = ''): static {
    $this->banner = $banner;
    $this->version = $version;

    return $this;
  }

  /**
   * Set the service that opens text in the user's external editor.
   *
   * @param \DrevOps\PhpTui\Screen\ExternalEditor $editor
   *   The editor service, so a test can answer for one without launching a
   *   program or depending on the environment naming one.
   *
   * @return $this
   *   The tester.
   */
  public function externalEditor(ExternalEditor $editor): static {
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
   *
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function confirmQuit(\Closure $ask): static {
    $this->assertOwnSetting(__FUNCTION__);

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
   * @throws \DrevOps\PhpTui\FormException
   *   When the interval is below 1 millisecond.
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function live(\Closure $tick, int $interval = ScreenController::INTERVAL): static {
    $this->assertOwnSetting(__FUNCTION__);

    $this->tick = $tick;
    $this->interval = ScreenController::validInterval($interval);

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
   *
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function fit(\Closure $fit): static {
    $this->assertOwnSetting(__FUNCTION__);

    $this->fit = $fit;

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
   * @throws \DrevOps\PhpTui\FormException
   *   When the stream is not an open stream resource.
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function watch(mixed $stream, \Closure $callback): static {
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
   * @throws \DrevOps\PhpTui\FormException
   *   When the value is not a resource at all.
   * @throws \LogicException
   *   When the tester was built from a facade, which owns this setting.
   */
  public function unwatch(mixed $stream): static {
    $this->assertOwnSetting(__FUNCTION__);

    $this->streams->unwatch($stream);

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
    $this->answers = NULL;
    $this->regions = [];
    $this->terminal = new BufferedTerminal($this->keystrokes($items), $this->columns, $this->rows);

    $controller = $this->controller()->observe(function (array $regions): void {
      $this->regions[] = $regions;
    });

    return $this->answers = $controller->run($this->terminal);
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

    // Every frame follows a screen clear, so the clear separates the frames;
    // the clear that ends the session is followed by no frame.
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
   *   When run() has not been called yet, or no frame was drawn at that index.
   */
  public function frame(int $index = -1): string {
    $frames = $this->frames();
    $at = $index < 0 ? count($frames) + $index : $index;

    if (!isset($frames[$at])) {
      throw self::noFrame(count($frames), $index);
    }

    return Ansi::strip($frames[$at]);
  }

  /**
   * What 1 of the screen's regions drew in a frame the last run() drew.
   *
   * The lines are the ones inside the region's own edges, so neither the
   * frame's border and gutter nor the region's border is part of them. Each
   * line is stripped of its ANSI escape sequences and trailing spaces, and the
   * blank rows the region was padded to are dropped from the end.
   *
   * @code
   * $tester->run(new Tick());
   * $this->assertSame('Crates weighed: 1', $tester->region(RegionName::Content));
   * @endcode
   *
   * @param \DrevOps\PhpTui\Screen\Layout\RegionNameInterface $name
   *   The region name, as the screen's layout declares it.
   * @param int $index
   *   The frame, counted as frame() counts them; -1 is the frame the session
   *   ended on.
   *
   * @return string
   *   The region's lines, separated by newlines.
   *
   * @throws \LogicException
   *   When run() has not been called yet, no frame was drawn at that index, or
   *   that frame drew no region of that name.
   */
  public function region(RegionNameInterface $name, int $index = -1): string {
    $key = (string) $name->value;

    if (!$this->terminal instanceof BufferedTerminal) {
      throw new \LogicException(self::NOT_RUN);
    }

    $at = $index < 0 ? count($this->regions) + $index : $index;

    if (!isset($this->regions[$at])) {
      throw self::noFrame(count($this->regions), $index);
    }

    $drawn = $this->regions[$at];

    if (!isset($drawn[$key])) {
      $names = $drawn === [] ? 'none' : implode(', ', array_keys($drawn));

      throw new \LogicException(sprintf('Frame %d drew no region "%s"; it drew: %s.', $index, $key, $names));
    }

    $lines = array_map(static fn(string $line): string => rtrim(Ansi::strip($line)), $drawn[$key]);

    while ($lines !== [] && end($lines) === '') {
      array_pop($lines);
    }

    return implode("\n", $lines);
  }

  /**
   * The exception for a frame index the last run() drew no frame at.
   *
   * @param int $drawn
   *   The frames it drew.
   * @param int $index
   *   The index asked for.
   *
   * @return \LogicException
   *   The exception.
   */
  protected static function noFrame(int $drawn, int $index): \LogicException {
    return new \LogicException(sprintf('The session drew %d frames, so there is none at index %d.', $drawn, $index));
  }

  /**
   * The controller the run drives.
   *
   * @return \DrevOps\PhpTui\Screen\ScreenController
   *   The controller.
   */
  protected function controller(): ScreenController {
    if ($this->tui instanceof Tui) {
      $options = $this->options->over($this->tui->configuredOptions())->over(self::defaults());
      $width = Tui::frameWidth($options, $this->columns);

      return $this->tui->controller($options, $this->theme ?? $this->themeName ?? $this->themeClass, $this->banner, $this->version, '', $width, FALSE, $this->supplied, $this->externalEditor);
    }

    $options = $this->themeOptions();

    $controller = new ScreenController(
      $this->panel,
      // The same width resolution the facade applies, against the scripted
      // terminal's columns. Every width is read from the theme, so only the
      // theme converts a terminal size to a frame size.
      $this->theme ?? $this->buildTheme($options, $this->columns),
      $this->supplied,
      $this->keys,
      $this->collector,
      $this->context,
      $this->layout,
      $this->border,
      $this->isClearingOnExit,
      $this->isFooterShown,
      $this->banner,
      $this->version,
      $this->externalEditor,
    );

    // A given theme was built for a width of its own, so a resize keeps it.
    $controller->relayout(fn(int $columns): ThemeInterface => $this->theme ?? $this->buildTheme($options, $columns));

    if ($this->tick instanceof \Closure) {
      $controller->live($this->tick, $this->interval);
    }

    if ($this->fit instanceof \Closure) {
      $controller->fit($this->fit);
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
   * @param \DrevOps\PhpTui\Theme\ThemeOptions $options
   *   The resolved display options.
   * @param int $columns
   *   The terminal's columns.
   *
   * @return \DrevOps\PhpTui\Theme\ThemeInterface
   *   The theme, laid out to the frame width for that terminal.
   */
  protected function buildTheme(ThemeOptions $options, int $columns): ThemeInterface {
    $width = Tui::frameWidth($options, $columns);

    $named = $this->themeName ?? $this->themeClass;

    if ($named === NULL) {
      return new DefaultTheme($width, $options);
    }

    return ThemeManager::create($named, $width, $options);
  }

  /**
   * The display options the theme is built from.
   *
   * The frame's border is set on the tester, not among these options. A theme
   * given a different border reports the room inside a frame that is not the
   * frame being drawn. Adding the border here keeps the 2 matched, and an
   * option a consumer sets by hand still wins.
   *
   * @return \DrevOps\PhpTui\Theme\ThemeOptions
   *   The options.
   */
  protected function themeOptions(): ThemeOptions {
    return $this->options->over(self::defaults())->withDefault(ThemeOption::Border, $this->border);
  }

  /**
   * The display options used where nothing else states one.
   *
   * @return \DrevOps\PhpTui\Theme\ThemeOptions
   *   The options.
   */
  protected static function defaults(): ThemeOptions {
    return ThemeOptions::create()
      ->with(ThemeOption::Color, FALSE)
      ->with(ThemeOption::Unicode, TRUE)
      ->with(ThemeOption::Mode, Mode::Dark);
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

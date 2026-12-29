<?php

declare(strict_types=1);

namespace DrevOps\PhpTui;

use DrevOps\PhpTui\Answers\Answers;
use DrevOps\PhpTui\Block\BlockInterface;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Block\Tree;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Handler\Context;
use DrevOps\PhpTui\Handler\HandlerRegistry;
use DrevOps\PhpTui\Input\KeyMap;
use DrevOps\PhpTui\Input\KeyMapManager;
use DrevOps\PhpTui\Primitive\Element\PrimitiveElementsInterface;
use DrevOps\PhpTui\Primitive\Output;
use DrevOps\PhpTui\Primitive\Progress;
use DrevOps\PhpTui\Resolver\InputResolver;
use DrevOps\PhpTui\Schema\AgentHelp;
use DrevOps\PhpTui\Schema\SchemaGenerator;
use DrevOps\PhpTui\Schema\SchemaValidator;
use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Collector;
use DrevOps\PhpTui\Screen\ExternalEditor;
use DrevOps\PhpTui\Screen\Layout\LayoutManager;
use DrevOps\PhpTui\Screen\Layout\LayoutName;
use DrevOps\PhpTui\Screen\Layout\LayoutNameInterface;
use DrevOps\PhpTui\Screen\Layout\RegionNameInterface;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Screen\Streams;
use DrevOps\PhpTui\Terminal\Terminal;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\Capability\OccupyCapableInterface;
use DrevOps\PhpTui\Theme\Capability\OverrideCapableInterface;
use DrevOps\PhpTui\Theme\Mode;
use DrevOps\PhpTui\Theme\Override\Overrides;
use DrevOps\PhpTui\Theme\ThemeBuilder;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Theme\ThemeManager;
use DrevOps\PhpTui\Theme\ThemeName;
use DrevOps\PhpTui\Theme\ThemeNameInterface;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptionInterface;
use DrevOps\PhpTui\Theme\ThemeOptions;
use DrevOps\PhpTui\Translation\Translator;

/**
 * The one-class entry point for collecting a form's answers.
 *
 * Wraps the collector, input resolver, schema tools and panel TUI so a consumer
 * can collect answers - headlessly or interactively - in a single call. It also
 * owns the global TUI runtime shared by every form: the theme, key bindings,
 * colour and glyph forcing, the key-hint footer, screen clearing and the active
 * language, each set through a fluent setter. Those internals stay reachable
 * via root() and registry() when a consumer wants finer control.
 *
 * @package DrevOps\PhpTui
 */
final class Tui {

  /**
   * The handler registry.
   */
  protected HandlerRegistry $registry;

  /**
   * The effective env-variable prefix for per-question overrides.
   */
  protected string $envPrefix;

  /**
   * The headless collector, created on first use.
   */
  protected ?Collector $collector = NULL;

  /**
   * The theme name or class.
   */
  protected ThemeNameInterface|string $themeName = ThemeName::Auto;

  /**
   * Display options passed to the interactive theme.
   */
  protected ThemeOptions $themeOptions;

  /**
   * The consumer's overrides, applied to whichever theme is selected.
   */
  protected ?Overrides $themeOverrides = NULL;

  /**
   * The layout name or class the screen is arranged by.
   */
  protected LayoutNameInterface|string $layout = LayoutName::Default;

  /**
   * The blocks put in the screen's own regions, in the order they were placed.
   *
   * @var list<array{region:string,block:\DrevOps\PhpTui\Block\BlockInterface,tail:bool}>
   */
  protected array $placements = [];

  /**
   * The direction each named region runs its blocks, where one was stated.
   *
   * @var array<string,\DrevOps\PhpTui\Screen\Axis>
   */
  protected array $flows = [];

  /**
   * The resolved key bindings; NULL uses the default preset.
   */
  protected ?KeyMap $keyMap = NULL;

  /**
   * Force ANSI colour on/off; NULL auto-detects.
   */
  protected ?bool $isColor = NULL;

  /**
   * Force Unicode/ASCII glyphs; NULL auto-detects.
   */
  protected ?bool $isUnicode = NULL;

  /**
   * Whether descriptions and notes render their markdown; off by default.
   */
  protected bool $isMarkdown = FALSE;

  /**
   * Expand the TUI to the whole terminal; NULL defers to the theme options.
   */
  protected ?bool $isFullscreen = NULL;

  /**
   * Whether the interactive TUI shows the contextual key-hint footer.
   */
  protected bool $isFooterShown = TRUE;

  /**
   * What chooses the hints the footer advertises, given the default ones.
   *
   * NULL advertises the default hints.
   *
   * @var (\Closure(list<\DrevOps\PhpTui\Input\Hint>): list<\DrevOps\PhpTui\Input\Hint>)|null
   */
  protected ?\Closure $hints = NULL;

  /**
   * Whether to clear the screen when the interactive TUI exits.
   */
  protected bool $isClearingOnExit = TRUE;

  /**
   * What runs each time the interactive TUI's wait for a key times out.
   *
   * NULL when the TUI redraws only on a key.
   *
   * @var (\Closure(int, \DrevOps\PhpTui\Screen\Size): void)|null
   */
  protected ?\Closure $tick = NULL;

  /**
   * The milliseconds the interactive TUI waits for a key before it ticks.
   */
  protected int $interval = ScreenController::INTERVAL;

  /**
   * What the interactive TUI gives the room its panel is drawn into.
   *
   * NULL when nothing sizes its content to the room.
   *
   * @var (\Closure(\DrevOps\PhpTui\Screen\Size): void)|null
   */
  protected ?\Closure $fit = NULL;

  /**
   * What decides whether the quit key ends the interactive TUI.
   *
   * NULL when the quit key ends it without asking.
   *
   * @var (\Closure(\DrevOps\PhpTui\Answers\Answers, \DrevOps\PhpTui\Screen\Session): bool)|null
   */
  protected ?\Closure $confirmQuit = NULL;

  /**
   * The streams the interactive TUI wakes on beside the keyboard.
   */
  protected Streams $streams;

  /**
   * The translator localizing chrome and questions (NULL leaves English).
   */
  protected ?Translator $translator = NULL;

  /**
   * Construct a TUI.
   *
   * @param \DrevOps\PhpTui\Builder\Form $form
   *   The form declaring the panels and fields to collect.
   * @param array<string> $handler_namespaces
   *   Namespaces searched, in order, for per-field consumer classes offering
   *   reusable static validate()/transform() behaviour.
   * @param string $env_prefix
   *   The env-variable prefix for per-question overrides; wins over the
   *   form-declared prefix, which wins over the "PHPTUI_" default.
   */
  public function __construct(protected Form $form, array $handler_namespaces = [], string $env_prefix = '') {
    $declared = $form->envPrefixText();
    $this->envPrefix = $env_prefix !== '' ? $env_prefix : ($declared !== '' ? $declared : 'PHPTUI_');
    $this->registry = new HandlerRegistry($handler_namespaces);
    $this->streams = new Streams();
    $this->themeOptions = new ThemeOptions();
  }

  /**
   * Select the theme, or state what it draws differently.
   *
   * A name picks the theme; {@see option()} sets its display options. A
   * closure receives a {@see \DrevOps\PhpTui\Theme\ThemeBuilder} and states the
   * elements the
   * selected theme draws differently; an element it does not name keeps the
   * theme's own value, so the closure is a patch rather than a replacement.
   * A palette change suits a theme subclass; a handful of glyphs suits the
   * closure.
   *
   * @code
   * $tui->theme(ThemeName::Mono)
   *   ->theme(fn(ThemeBuilder $t) => $t
   *     ->breadcrumb(fn(BreadcrumbOverrides $b) => $b->separator('›', '>'))
   *     ->field(fn(FieldOverrides $f) => $f->selector('❯', '>')));
   * @endcode
   *
   * @param \DrevOps\PhpTui\Theme\ThemeNameInterface|string|\Closure $theme
   *   The theme name or class - ThemeName::Auto, the default, auto-detects
   *   light/dark from the terminal background - or an
   *   `fn (ThemeBuilder $t): void` stating what the selected theme draws
   *   differently.
   *
   * @return $this
   *   The facade.
   */
  public function theme(ThemeNameInterface|string|\Closure $theme): static {
    if ($theme instanceof \Closure) {
      $builder = new ThemeBuilder();
      $theme($builder);
      $this->themeOverrides = $builder->overrides();

      return $this;
    }

    $this->themeName = $theme;

    return $this;
  }

  /**
   * Set a display option of the theme.
   *
   * The theme validates the option when it is built, so an option it does not
   * read, or a value the option does not allow, throws there.
   *
   * @code
   * $tui->option(ThemeOption::Border, Border::None)->option(ThemeOption::Spacing, Spacing::Normal);
   * @endcode
   *
   * @param \DrevOps\PhpTui\Theme\ThemeOptionInterface $option
   *   The option: a {@see ThemeOption} case, or a case a custom theme reads.
   * @param mixed $value
   *   The value: an enum case, a boolean or a non-negative integer, as the
   *   option allows.
   *
   * @return $this
   *   The facade.
   */
  public function option(ThemeOptionInterface $option, mixed $value): static {
    $this->themeOptions = $this->themeOptions->with($option, $value);

    return $this;
  }

  /**
   * Build the selected theme and apply the consumer's overrides.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface|\DrevOps\PhpTui\Theme\ThemeNameInterface|string|null $name
   *   A built theme, used as it stands; or the theme name or class to build,
   *   where NULL falls back to the facade's theme.
   * @param int $width
   *   The frame width.
   * @param \DrevOps\PhpTui\Theme\ThemeOptions $options
   *   The resolved display options.
   *
   * @return \DrevOps\PhpTui\Theme\ThemeInterface
   *   The theme.
   */
  protected function buildTheme(ThemeInterface|ThemeNameInterface|string|null $name, int $width, ThemeOptions $options): ThemeInterface {
    $theme = $name instanceof ThemeInterface ? $name : ThemeManager::create($this->resolveTheme($name), $width, $options);

    // Overrides apply only through a theme's own override capability, so a
    // theme without it is used unchanged rather than rejected.
    if (!$this->themeOverrides instanceof Overrides || !$theme instanceof OverrideCapableInterface) {
      return $theme;
    }

    return $theme->overrides($this->themeOverrides);
  }

  /**
   * Set the layout the interactive screen is arranged by.
   *
   * The name resolves through the layout manager - a shipped layout, one
   * registered by the consumer, or a class - and an unknown name throws here
   * rather than mid-session. Headless collection is unaffected, since a layout
   * exists only to arrange drawing.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutNameInterface|string $layout
   *   The layout name or class.
   *
   * @return $this
   *   The facade.
   */
  public function layout(LayoutNameInterface|string $layout): static {
    $this->layout = $layout;
    $this->assertRegions();

    return $this;
  }

  /**
   * Put a consumer block in one of the screen's regions.
   *
   * The regions around the form belong to the session rather than the form,
   * so their extra blocks are placed here rather than declared on a panel: a
   * note beside the trail, a version string beside the key hints. The built-in
   * blocks are placed first, so a placed block follows the trail or the hints
   * its region already holds.
   *
   * The $tail flag selects which end of the region's run the block packs
   * from. Packing from the end puts a block against the far edge - the right
   * of a region running across, the last row of one running down - and where
   * the 2 runs meet, a block packed from the start keeps its space.
   *
   * @code
   * $tui->layout(LayoutName::Default)
   *   ->place(RegionName::Header, new Markup('preview', '(read-only preview)'))
   *   ->place(RegionName::Footer, new Markup('version', 'v1.2.3'), tail: TRUE)
   *   ->flow(RegionName::Footer, Axis::Columns);
   * @endcode
   *
   * @param \DrevOps\PhpTui\Screen\Layout\RegionNameInterface $region
   *   The region name, as the layout declares it.
   * @param \DrevOps\PhpTui\Block\BlockInterface $block
   *   The block.
   * @param bool $tail
   *   Whether it packs from the end of the region's run rather than the start.
   *
   * @return $this
   *   The facade.
   */
  public function place(RegionNameInterface $region, BlockInterface $block, bool $tail = FALSE): static {
    $this->placements[] = ['region' => (string) $region->value, 'block' => $block, 'tail' => $tail];
    $this->assertRegions();

    return $this;
  }

  /**
   * Run one region's blocks across it rather than down it.
   *
   * A region the layout declared running one way is turned the other way
   * here, so a form needs no layout of its own every time 2 blocks belong
   * on the same line. A region running across gives each block the width it
   * drew; one running down gives each a row. On either axis, a region that
   * was not declared to scroll clips what overflows it.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\RegionNameInterface $region
   *   The region name, as the layout declares it.
   * @param \DrevOps\PhpTui\Screen\Axis $axis
   *   The direction its blocks run.
   *
   * @return $this
   *   The facade.
   */
  public function flow(RegionNameInterface $region, Axis $axis): static {
    $this->flows[(string) $region->value] = $axis;
    $this->assertRegions();

    return $this;
  }

  /**
   * Check that the layout declares every region name stated so far.
   *
   * Every setter that can invalidate the check re-runs it, so an unknown name
   * throws at the call that stated it, whichever order the layout and the
   * regions were named in.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the layout declares no region of a stated name.
   */
  protected function assertRegions(): void {
    $arranged = LayoutManager::create($this->layout);

    foreach ([...array_column($this->placements, 'region'), ...array_keys($this->flows)] as $name) {
      $arranged->named((string) $name);
    }
  }

  /**
   * Set the key-binding preset and optional overrides.
   *
   * The preset names the base bindings ("default", "vim", "view" for a screen
   * with no fields, a registered name, or a preset class); each override is a
   * {@see \DrevOps\PhpTui\Input\Binding} naming a scope, an action and its
   * keys, applied on top of the preset, or a
   * {@see \DrevOps\PhpTui\Input\Command} running a handler of the caller's own
   * from the panel hub. Conflicting, un-typeable or malformed bindings throw
   * here, not mid-session.
   *
   * @param string $preset
   *   The preset name or class. Empty selects the default preset.
   * @param list<\DrevOps\PhpTui\Input\Binding|\DrevOps\PhpTui\Input\Command> $overrides
   *   Bindings applied on top of the preset.
   *
   * @return $this
   *   The facade.
   */
  public function keys(string $preset = '', array $overrides = []): static {
    $this->keyMap = KeyMapManager::create($preset, $overrides);

    return $this;
  }

  /**
   * Ask before the quit key ends the interactive TUI.
   *
   * The confirmation runs when the quit key would end the session, never when
   * it closes a dialog. It returns TRUE to leave now and FALSE to stay. To
   * ask, it returns FALSE and puts a question on the screen, which a command
   * answers by closing the session with a result. The interrupt key always
   * aborts without asking.
   *
   * @code
   * $prompt = new Markup('prompt', '');
   * $tui->place(RegionName::Header, $prompt, tail: TRUE)
   *   ->confirmQuit(function () use ($prompt): bool {
   *     $prompt->body('Leave the market? D to leave the stall open, C to close it');
   *     return FALSE;
   *   })
   *   ->keys('default', [
   *     new Command('leave open', fn($answers, Session $session) => $session->close('open'), 'd'),
   *     new Command('close stall', fn($answers, Session $session) => $session->close('closed'), 'c'),
   *   ]);
   * $result = $tui->interact()->result;
   * @endcode
   *
   * @param \Closure(\DrevOps\PhpTui\Answers\Answers, \DrevOps\PhpTui\Screen\Session): bool $ask
   *   What decides, given the answers as they stand and the session, which it
   *   may close with a result itself.
   *
   * @return $this
   *   The facade.
   */
  public function confirmQuit(\Closure $ask): static {
    $this->confirmQuit = $ask;

    return $this;
  }

  /**
   * Force ANSI colour on or off.
   *
   * @param bool|null $color
   *   TRUE/FALSE to force, NULL to auto-detect.
   *
   * @return $this
   *   The facade.
   */
  public function color(?bool $color): static {
    $this->isColor = $color;

    return $this;
  }

  /**
   * Force Unicode or ASCII glyphs.
   *
   * @param bool|null $unicode
   *   TRUE/FALSE to force, NULL to auto-detect.
   *
   * @return $this
   *   The facade.
   */
  public function unicode(?bool $unicode): static {
    $this->isUnicode = $unicode;

    return $this;
  }

  /**
   * Render a lightweight markdown subset in field descriptions and notes.
   *
   * With this on, description and note text carries `**bold**`, `*emphasis*`,
   * `` `code` ``, `[text](url)` links and `- ` bullet lists, mapped to the
   * theme's style atoms. Links resolve either way; this only enables the rest
   * of the subset. Headless collection and incapable terminals fall back to
   * clean plain text.
   *
   * @param bool $markdown
   *   Whether markdown is rendered.
   *
   * @return $this
   *   The facade.
   */
  public function markdown(bool $markdown = TRUE): static {
    $this->isMarkdown = $markdown;

    return $this;
  }

  /**
   * Expand the interactive TUI to the whole terminal screen.
   *
   * Sugar for ThemeOption::Fullscreen: the frame stretches to the terminal,
   * bounded by ThemeOption::MaxWidth and ThemeOption::MaxHeight. A frame that
   * a bound keeps smaller than the terminal anchors to ThemeOption::HAlign and
   * ThemeOption::VAlign. Below ThemeOption::MinWidth (by default measured from
   * the content) or ThemeOption::MinHeight the TUI shows a resize notice
   * instead of a broken layout. Headless collection is unaffected.
   *
   * @param bool $fullscreen
   *   Whether to expand to the whole terminal.
   *
   * @return $this
   *   The facade.
   */
  public function fullscreen(bool $fullscreen = TRUE): static {
    $this->isFullscreen = $fullscreen;

    return $this;
  }

  /**
   * Set whether the contextual key-hint footer is shown.
   *
   * @param bool $show
   *   Whether to show the footer.
   *
   * @return $this
   *   The facade.
   */
  public function footer(bool $show): static {
    $this->isFooterShown = $show;

    return $this;
  }

  /**
   * Choose the hints the footer advertises while the interactive TUI runs.
   *
   * The provider runs on every frame, given the hints the footer would show
   * there - the panel's or the open field's keys, then quit and help - and
   * returns the hints to show instead. Return them filtered or extended to
   * adjust the line, or return a list of its own to replace it. A hint naming
   * a command shows the command's first key, and only where the command runs.
   * The provider never runs when the footer is off.
   *
   * @code
   * $view = 'live';
   * $details = new Command('details', function () use (&$view): void {
   *   $view = 'details';
   * }, 'd');
   * $tui->keys('default', [$details])
   *   ->hints(function (array $hints) use (&$view, $details): array {
   *     return $view === 'live' ? $hints : [new Hint('back', Action::Back)];
   *   });
   * @endcode
   *
   * @param \Closure(list<\DrevOps\PhpTui\Input\Hint>): list<\DrevOps\PhpTui\Input\Hint> $hints
   *   The provider, given the default hints.
   *
   * @return $this
   *   The facade.
   */
  public function hints(\Closure $hints): static {
    $this->hints = $hints;

    return $this;
  }

  /**
   * Set whether to clear the screen when the TUI exits.
   *
   * @param bool $clear
   *   Whether to clear on exit.
   *
   * @return $this
   *   The facade.
   */
  public function clearOnExit(bool $clear): static {
    $this->isClearingOnExit = $clear;

    return $this;
  }

  /**
   * Make the interactive TUI live: redraw on a timer as well as on a key.
   *
   * The TUI waits for a key for the interval and runs the tick each time the
   * wait times out. The tick changes the blocks it holds - a markup placed with
   * place() or declared on a panel - and the screen redraws when the frame
   * changed. A resized terminal redraws at its new size. Headless collection
   * is unaffected.
   *
   * The tick is also given the room the current panel is drawn into, so it
   * can size what it shows without reading the terminal.
   *
   * @code
   * $clock = new Markup('clock', 'Waiting for the first crate');
   * $tui->place(RegionName::Header, $clock)
   *   ->live(fn(int $count, Size $size) => $clock->body(sprintf('%d crates weighed, %d rows free', $count, $size->rows)), 500);
   * @endcode
   *
   * @param \Closure(int, \DrevOps\PhpTui\Screen\Size): void $tick
   *   What runs on each timeout, given the number of ticks so far, counted
   *   from 1, and the room the current panel is drawn into.
   * @param int $interval
   *   The milliseconds to wait for a key before ticking, at least 1.
   *
   * @return $this
   *   The facade.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the interval is below 1 millisecond.
   */
  public function live(\Closure $tick, int $interval = ScreenController::INTERVAL): static {
    $this->tick = $tick;
    $this->interval = ScreenController::validInterval($interval);

    return $this;
  }

  /**
   * Size content to the room the panel is drawn into, from the first frame.
   *
   * The callback runs once before the interactive TUI draws its first frame,
   * and again each time it finds the terminal at a new size. A tick is also
   * given the room, but only from the first timeout, so content sized only in
   * the tick is drawn at a guessed size until then. Headless collection never
   * calls it.
   *
   * @code
   * $tui->fit(fn(Size $size) => $log->limit(max(1, $size->rows)));
   * @endcode
   *
   * @param \Closure(\DrevOps\PhpTui\Screen\Size): void $fit
   *   What runs, given the room the current panel is drawn into.
   *
   * @return $this
   *   The facade.
   */
  public function fit(\Closure $fit): static {
    $this->fit = $fit;

    return $this;
  }

  /**
   * Wake the interactive TUI when a stream has output, and run a callback.
   *
   * The TUI waits on the stream beside the keyboard, so output on it runs the
   * callback at once rather than on the next tick, and the screen redraws when
   * the frame changed. The callback reads what arrived. A stream that is
   * closed, or at its end after the callback, is unwatched. The TUI waits on
   * watched streams even when it is not live. Headless collection never reads
   * them.
   * On Windows a stream never wakes the TUI.
   *
   * @code
   * $sorter = proc_open([PHP_BINARY, 'sort.php'], [1 => ['pipe', 'w']], $pipes);
   * stream_set_blocking($pipes[1], FALSE);
   * $tui->watch($pipes[1], fn($pipe) => $log->body($log->bodyText() . fread($pipe, 8192)));
   * @endcode
   *
   * @param mixed $stream
   *   An open stream resource, such as a pipe from proc_open().
   * @param \Closure(resource): void $callback
   *   What runs when the stream has output, given the stream to read from.
   *
   * @return $this
   *   The facade.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the stream is not an open stream resource.
   */
  public function watch(mixed $stream, \Closure $callback): static {
    $this->streams->watch($stream, $callback);

    return $this;
  }

  /**
   * Stop waking the interactive TUI on a stream.
   *
   * Applies from the next wait when called while the TUI runs, such as from a
   * stream's callback or a tick.
   *
   * @param mixed $stream
   *   The stream, open or already closed; one that is not watched is ignored.
   *
   * @return $this
   *   The facade.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the value is not a resource at all.
   */
  public function unwatch(mixed $stream): static {
    $this->streams->unwatch($stream);

    return $this;
  }

  /**
   * Set the translator localizing chrome and questions.
   *
   * The translator carries the active language and catalog sources and is
   * activated process-wide so `t()` resolves during a run. Without one, every
   * string renders in its English source.
   *
   * @param \DrevOps\PhpTui\Translation\Translator $translator
   *   The translator.
   *
   * @return $this
   *   The facade.
   */
  public function translator(Translator $translator): static {
    $this->translator = $translator;

    return $this;
  }

  /**
   * Collect answers, interactively on a terminal or headlessly otherwise.
   *
   * Routes to interact() when no prompts are supplied and standard input is a
   * TTY, and to collect() otherwise. Pass $interactive to force a mode - for
   * example from a console framework's own interactivity detection.
   *
   * @param string $prompts
   *   Answers as a JSON string (or a path to a JSON file), empty for none.
   * @param string $version
   *   The version stamped into the context (and shown below the banner).
   * @param string $directory
   *   The target directory (defaults to the current working directory).
   * @param bool|null $interactive
   *   TRUE/FALSE to force the mode; NULL auto-detects from the prompts and
   *   the standard-input TTY.
   * @param bool $update
   *   Whether to enable discovery against an existing project. Discovery
   *   feeds the chosen mode's initial state: the panels open pre-filled
   *   interactively, and the headless answers resolve to the same values.
   *
   * @return \DrevOps\PhpTui\Answers\Answers
   *   The collected answers.
   *
   * @throws \DrevOps\PhpTui\CollectException
   *   When the answers cannot be taken as they were given.
   * @throws \DrevOps\PhpTui\InterruptException
   *   When the user aborts the interactive session with the interrupt key.
   * @throws \DrevOps\PhpTui\CancelException
   *   When the user dismisses the interactive session via the cancel button.
   */
  public function run(string $prompts = '', string $version = '', string $directory = '', ?bool $interactive = NULL, bool $update = FALSE): Answers {
    $interactive ??= $prompts === '' && defined('STDIN') && stream_isatty(STDIN);

    return $interactive ? $this->interact(version: $version, directory: $directory, update: $update) : $this->collect($prompts, $directory, $update, $version);
  }

  /**
   * Collect answers non-interactively from a JSON payload and the environment.
   *
   * @param string $prompts
   *   Answers as a JSON string or a path to a JSON file; empty relies on the
   *   environment, discovered values when $update is set, derived values and
   *   defaults.
   * @param string $directory
   *   The target directory (defaults to the current working directory).
   * @param bool $update
   *   Whether to enable discovery against an existing project.
   * @param string $version
   *   The version stamped into the context.
   *
   * @return \DrevOps\PhpTui\Answers\Answers
   *   The collected answers.
   */
  public function collect(string $prompts = '', string $directory = '', bool $update = FALSE, string $version = ''): Answers {
    // Restore this facade's language at the operation boundary: another
    // facade's operation may have replaced the shared one.
    Translator::shared($this->translator);
    $root = $this->root();
    $inputs = (new InputResolver($this->envPrefix))->resolve(Tree::fields($root), $prompts, getenv());

    $this->collector ??= new Collector($this->registry, $this->form->fixups());

    return $this->collector->answers($root, $inputs, $this->context($directory, $update, $version));
  }

  /**
   * Show a progress indicator while a slow callback runs.
   *
   * The callback receives the {@see \DrevOps\PhpTui\Primitive\Progress} and
   * drives it with `advance()`; its return value is passed straight back.
   * With no total the indicator is an animated spinner - each advance ticks a
   * frame; with a total it is a bar that fills as it advances, with a step
   * count and label. The active theme draws it, so it matches the panel's
   * look and honours the colour and Unicode switches. On an interactive
   * terminal it animates and settles when the callback returns; off a TTY it
   * prints the caption once as a plain line and emits no control sequences.
   *
   * @param int|null $total
   *   The number of steps for a determinate bar, or NULL for an indeterminate
   *   spinner.
   * @param string $caption
   *   The caption shown beside the indicator.
   * @param \Closure(\DrevOps\PhpTui\Primitive\Progress): TReturn $work
   *   The work to run; it receives the progress primitive and its result is
   *   returned.
   * @param \DrevOps\PhpTui\Terminal\Terminal|null $terminal
   *   The terminal to draw on (defaults to a real one on standard error).
   *
   * @return TReturn
   *   The callback's return value.
   *
   * @template TReturn
   */
  public function progress(?int $total, string $caption, \Closure $work, ?Terminal $terminal = NULL): mixed {
    // Restore this facade's language at the operation boundary (see collect()).
    Translator::shared($this->translator);

    $terminal ??= self::primitiveTerminal();

    $theme = $this->buildTheme(NULL, ThemeInterface::DEFAULT_WIDTH, $this->primitiveThemeOptions());

    return (new Progress($terminal, self::pieces($theme), $terminal->isOutputTty(), $total, $caption))->run($work);
  }

  /**
   * The output primitives for the chrome around a form run.
   *
   * Boxes, status lines and definition lists a consumer writes before, after or
   * between form runs - a welcome box, a "ready" summary, the next steps. The
   * active theme draws them, so they match the panel's look and honour the
   * colour and Unicode switches, and they wrap to the terminal's width. Off an
   * interactive terminal the colour is dropped unless it was forced, so a
   * captured log holds clean text.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal|null $terminal
   *   The terminal to write to (defaults to a real one on standard error).
   *
   * @return \DrevOps\PhpTui\Primitive\Output
   *   The output primitive; one instance writes any number of pieces.
   */
  public function output(?Terminal $terminal = NULL): Output {
    // Restore this facade's language at the operation boundary (see collect()).
    Translator::shared($this->translator);

    $terminal ??= self::primitiveTerminal();

    $options = $this->primitiveThemeOptions($terminal->isOutputTty());
    $theme = $this->buildTheme(NULL, self::frameWidth($options, $terminal->columns()), $options);

    return new Output($terminal, self::pieces($theme));
  }

  /**
   * The theme, narrowed to the finished pieces a primitive writes.
   *
   * A card, a grid, a status line and a bar are composed rather than styled,
   * so a theme that implements none of them fails here with a named error
   * rather than at the first line it writes.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   *
   * @return \DrevOps\PhpTui\Primitive\Element\PrimitiveElementsInterface
   *   The theme, able to draw them.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the theme does not implement the elements.
   */
  protected static function pieces(ThemeInterface $theme): PrimitiveElementsInterface {
    if (!$theme instanceof PrimitiveElementsInterface) {
      $elements = PrimitiveElementsInterface::class;

      throw new FormException(Translator::t('@theme cannot draw a primitive: it does not implement @elements.', [
        '@theme' => $theme::class,
        '@elements' => $elements,
      ]));
    }

    return $theme;
  }

  /**
   * Collect answers interactively through the panel TUI.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeNameInterface|string|null $theme
   *   The theme name or class. NULL falls back to the facade's theme;
   *   ThemeName::Auto auto-detects light/dark from the terminal background.
   * @param string $banner
   *   An optional start banner.
   * @param string $version
   *   An optional version shown below the banner and stamped into the context.
   * @param string $directory
   *   The target directory (defaults to the current working directory).
   * @param bool $update
   *   Whether discovery pre-fills the panels from an existing project, with the
   *   detected values carrying their `detected` provenance badge.
   * @param \DrevOps\PhpTui\Terminal\Terminal|null $terminal
   *   The terminal to drive (defaults to a real one).
   *
   * @return \DrevOps\PhpTui\Answers\Answers
   *   The collected answers; their result is what caller code closed the
   *   session with through {@see \DrevOps\PhpTui\Screen\Session::close()}.
   *
   * @throws \DrevOps\PhpTui\CollectException
   *   When the answers cannot be taken as they were given.
   * @throws \DrevOps\PhpTui\InterruptException
   *   When the user aborts the interactive session with the interrupt key.
   * @throws \DrevOps\PhpTui\CancelException
   *   When the user dismisses the interactive session via the cancel button.
   */
  public function interact(ThemeNameInterface|string|null $theme = NULL, string $banner = '', string $version = '', string $directory = '', bool $update = FALSE, ?Terminal $terminal = NULL): Answers {
    if (!$terminal instanceof Terminal) {
      // @codeCoverageIgnoreStart
      $terminal = new Terminal();
      // @codeCoverageIgnoreEnd
    }

    $options = $this->resolveThemeOptions($terminal);

    return $this->controller($options, $theme, $banner, $version, $directory, self::frameWidth($options, $terminal->columns()), $update)->run($terminal);
  }

  /**
   * Build the session that drives the form for the resolved display options.
   *
   * Builds the tree the form declares, resolves the theme and banner and
   * wires the session, so a caller that supplies its own terminal (a real
   * one, or a scripted one for tests) can run the session against it.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeOptions $options
   *   The resolved theme display options (colour, Unicode, mode).
   * @param \DrevOps\PhpTui\Theme\ThemeInterface|\DrevOps\PhpTui\Theme\ThemeNameInterface|string|null $theme
   *   A built theme, used as it stands; or the theme name or class to build,
   *   where NULL falls back to the facade's theme.
   * @param string $banner
   *   An optional start banner; empty falls back to the form's banner.
   * @param string $version
   *   An optional version shown below the banner and stamped into the context.
   * @param string $directory
   *   The target directory (defaults to the current working directory).
   * @param int $width
   *   The frame width the theme lays out to (the terminal width when
   *   fullscreen is on).
   * @param bool $update
   *   Whether discovery pre-fills the initial state from an existing project.
   * @param array<string,mixed> $supplied
   *   Values supplied for the fields, keyed by field id.
   * @param \DrevOps\PhpTui\Screen\ExternalEditor|null $external_editor
   *   What hands a passage of text to an editor; NULL uses the environment's.
   *
   * @return \DrevOps\PhpTui\Screen\ScreenController
   *   The session, ready to run against a terminal.
   *
   * @internal
   *   Public for the {@see \DrevOps\PhpTui\Testing\TuiTester} and
   *   {@see \DrevOps\PhpTui\Testing\ScreenTester} harnesses; consumers collect
   *   through run(), collect() or interact().
   */
  public function controller(ThemeOptions $options, ThemeInterface|ThemeNameInterface|string|null $theme = NULL, string $banner = '', string $version = '', string $directory = '', int $width = ThemeInterface::DEFAULT_WIDTH, bool $update = FALSE, array $supplied = [], ?ExternalEditor $external_editor = NULL): ScreenController {
    // Restore this facade's language before rendering (see collect()).
    Translator::shared($this->translator);

    $drawn = $this->buildTheme($theme, $width, $options);

    $controller = new ScreenController(
      $this->root(),
      $drawn,
      $supplied,
      $this->keyMap ?? KeyMapManager::create(),
      new Collector($this->registry, $this->form->fixups()),
      $this->context($directory, $update, $version),
      // The border must match the frame the theme laid its rows out to, so it
      // is read back off the built theme rather than resolved a second time.
      // A theme without the occupy capability gets no border.
      layout: $this->layout,
      border: $drawn instanceof OccupyCapableInterface ? $drawn->borderStyle() : Border::None,
      isClearingOnExit: $this->isClearingOnExit,
      isFooterShown: $this->isFooterShown,
      banner: $banner !== '' ? $banner : $this->form->bannerText(),
      version: $version,
      external_editor: $external_editor,
      placements: $this->placements,
      flows: $this->flows,
    );

    $controller->relayout(fn(int $columns): ThemeInterface => $this->buildTheme($theme, self::frameWidth($options, $columns), $options));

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
   * The frame width the theme lays out to for the resolved options.
   *
   * A fullscreen frame lays out to the terminal's width (the theme caps it
   * with ThemeOption::MaxWidth); the width is fixed for the session, like the
   * theme, unless a live session's terminal is resized.
   * Anything else lays out to the default width, clamped to the terminal:
   * rows and right-aligned badges sized past the terminal hard-wrap onto
   * the next line and corrupt the whole layout below them.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeOptions $options
   *   The resolved theme display options.
   * @param int $terminal_width
   *   The terminal's width in columns.
   *
   * @return int
   *   The frame width.
   */
  public static function frameWidth(ThemeOptions $options, int $terminal_width): int {
    if ($options->get(ThemeOption::Fullscreen) === TRUE) {
      return $terminal_width;
    }

    return $terminal_width > 0 ? min(ThemeInterface::DEFAULT_WIDTH, $terminal_width) : ThemeInterface::DEFAULT_WIDTH;
  }

  /**
   * The machine-readable description of every question.
   *
   * The shape is the library's own, not JSON Schema.
   *
   * @param \DrevOps\PhpTui\Handler\Context|null $context
   *   The context a closure default is evaluated against; NULL uses an empty
   *   context carrying no prior answers.
   *
   * @return array<string,mixed>
   *   The schema, keyed by `prompts`.
   */
  public function schema(?Context $context = NULL): array {
    return (new SchemaGenerator($this->root(), $context ?? new Context(), $this->envPrefix))->generate();
  }

  /**
   * The JSON Schema an agent answers the form against non-interactively.
   *
   * @param \DrevOps\PhpTui\Handler\Context|null $context
   *   The context a closure default is evaluated against; NULL uses an empty
   *   context carrying no prior answers.
   *
   * @return string
   *   The JSON Schema, pretty-printed.
   */
  public function agentHelp(?Context $context = NULL): string {
    return (new AgentHelp($this->root(), $context ?? new Context(), $this->envPrefix))->generate();
  }

  /**
   * Validate an answer set against the schema.
   *
   * @param array<string,mixed> $answers
   *   The answers to validate.
   * @param \DrevOps\PhpTui\Handler\Context|null $context
   *   The context an options resolver is evaluated against, its answers
   *   replaced by the ones under validation; NULL uses an empty context.
   *
   * @return list<string>
   *   The validation errors (empty when valid).
   *
   * @throws \DrevOps\PhpTui\CollectException
   *   When a query source cannot answer.
   */
  public function validate(array $answers, ?Context $context = NULL): array {
    return (new SchemaValidator($this->root(), $context ?? new Context(), $this->registry))->validate($answers);
  }

  /**
   * The handler registry.
   *
   * @return \DrevOps\PhpTui\Handler\HandlerRegistry
   *   The handler registry.
   */
  public function registry(): HandlerRegistry {
    return $this->registry;
  }

  /**
   * The declared block tree: the panel every declared panel hangs from.
   *
   * The rows a form asks about are state: a set of options supplied from
   * elsewhere is stored on the block holding it, so one tree carries the
   * declaration and its state. Every operation on this facade reads that one
   * tree.
   *
   * @return \DrevOps\PhpTui\Block\Panel
   *   The root panel.
   */
  public function root(): Panel {
    return $this->form->root();
  }

  /**
   * Resolve the interactive theme name.
   *
   * The argument wins over the facade's theme; ThemeName::Auto selects the
   * default theme. The dark/light mode is a display option resolved
   * separately.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeNameInterface|string|null $theme
   *   The theme argument (NULL to fall back to the facade's theme).
   *
   * @return \DrevOps\PhpTui\Theme\ThemeNameInterface|string
   *   The resolved theme name or class.
   */
  protected function resolveTheme(ThemeNameInterface|string|null $theme): ThemeNameInterface|string {
    $name = $theme ?? $this->themeName;

    return $name === ThemeName::Auto ? ThemeName::Default : $name;
  }

  /**
   * Build the theme's display options, auto-detecting what the consumer omits.
   *
   * The facade's options win; anything unset for colour, Unicode and the
   * dark/light mode is filled from the detected terminal capabilities. The mode
   * follows the background only when colour is on - with colour off the palette
   * is invisible, so the background query is skipped.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal queried for its background during detection.
   *
   * @return \DrevOps\PhpTui\Theme\ThemeOptions
   *   The resolved options.
   */
  protected function resolveThemeOptions(Terminal $terminal): ThemeOptions {
    $options = $this->configuredOptions()
      ->withDefault(ThemeOption::Color, $this->resolvedColor())
      ->withDefault(ThemeOption::Unicode, $this->resolvedUnicode());

    // The background is queried only when no mode was stated.
    if ($options->has(ThemeOption::Mode)) {
      return $options;
    }

    return $options->with(ThemeOption::Mode, $options->get(ThemeOption::Color) === TRUE ? Terminal::detectMode($terminal->queryBackground()) : Mode::Dark);
  }

  /**
   * The theme's display options as the consumer stated them.
   *
   * A theme option wins over the switch of the same name. The markdown switch
   * is always present. Colour, Unicode and fullscreen are absent unless they
   * were forced or set as a theme option, and nothing is read off the terminal.
   *
   * @return \DrevOps\PhpTui\Theme\ThemeOptions
   *   The options.
   *
   * @internal
   *   Public for the {@see \DrevOps\PhpTui\Testing\ScreenTester} harness, which
   *   fills the absent switches with fixed values rather than detected ones.
   */
  public function configuredOptions(): ThemeOptions {
    $options = $this->themeOptions;

    if ($this->isColor !== NULL) {
      $options = $options->withDefault(ThemeOption::Color, $this->isColor);
    }

    if ($this->isUnicode !== NULL) {
      $options = $options->withDefault(ThemeOption::Unicode, $this->isUnicode);
    }

    $options = $options->withDefault(ThemeOption::Markdown, $this->isMarkdown);

    if ($this->isFullscreen !== NULL) {
      $options = $options->withDefault(ThemeOption::Fullscreen, $this->isFullscreen);
    }

    return $options;
  }

  /**
   * The resolved colour switch: the forced value, else auto-detection.
   *
   * @return bool
   *   Whether colour is on.
   */
  protected function resolvedColor(): bool {
    return $this->isColor ?? Terminal::detectColor();
  }

  /**
   * The resolved Unicode switch: the forced value, else auto-detection.
   *
   * @return bool
   *   Whether Unicode glyphs are on.
   */
  protected function resolvedUnicode(): bool {
    return $this->isUnicode ?? Terminal::detectUnicode();
  }

  /**
   * A real terminal that draws a primitive's output on standard error.
   *
   * A primitive is chrome, not data, so it writes to standard error and
   * leaves standard output to a consumer's own results.
   *
   * @return \DrevOps\PhpTui\Terminal\Terminal
   *   The terminal.
   */
  protected static function primitiveTerminal(): Terminal {
    // @codeCoverageIgnoreStart
    return new Terminal(defined('STDERR') ? STDERR : NULL);
    // @codeCoverageIgnoreEnd
  }

  /**
   * The theme display options for a primitive, filling what the consumer omits.
   *
   * Mirrors resolveThemeOptions() for colour and Unicode, but a primitive draws
   * a single line rather than a framed panel, so it skips the background query
   * and leaves the dark/light mode at dark unless the consumer set one.
   *
   * @param bool|null $tty
   *   Whether the primitive's output stream is an interactive terminal, or NULL
   *   to leave auto-detected colour alone. Escape codes written to a redirected
   *   stream land in the captured text rather than on a terminal, so an
   *   auto-detected colour switches off there; a forced one still wins.
   *
   * @return \DrevOps\PhpTui\Theme\ThemeOptions
   *   The resolved options.
   */
  protected function primitiveThemeOptions(?bool $tty = NULL): ThemeOptions {
    return $this->themeOptions
      // A forced colour wins over the stream: only auto-detection also
      // requires an interactive stream, where the escape codes have an effect.
      ->withDefault(ThemeOption::Color, $this->isColor ?? (Terminal::detectColor() && ($tty ?? TRUE)))
      ->withDefault(ThemeOption::Unicode, $this->resolvedUnicode())
      ->withDefault(ThemeOption::Markdown, $this->isMarkdown)
      ->withDefault(ThemeOption::Mode, Mode::Dark);
  }

  /**
   * Build a run context for the target directory.
   *
   * @param string $directory
   *   The target directory (empty for the current working directory).
   * @param bool $update
   *   Whether discovery is enabled.
   * @param string $version
   *   The version stamped into the context.
   *
   * @return \DrevOps\PhpTui\Handler\Context
   *   The context.
   */
  protected function context(string $directory, bool $update, string $version): Context {
    return new Context($directory !== '' ? $directory : (string) getcwd(), [], $update, $version);
  }

}

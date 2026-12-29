<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen;

use DrevOps\PhpTui\Answers\Answers;
use DrevOps\PhpTui\Answers\Provenance;
use DrevOps\PhpTui\Block\Actions;
use DrevOps\PhpTui\Block\BlockInterface;
use DrevOps\PhpTui\Block\Breadcrumb;
use DrevOps\PhpTui\Block\Capability\DependCapableInterface;
use DrevOps\PhpTui\Block\Capability\TrackCapableInterface;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\Legend;
use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\Block\Mode;
use DrevOps\PhpTui\Block\Option;
use DrevOps\PhpTui\Block\OptionType;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Block\Progress;
use DrevOps\PhpTui\Block\RenderMode;
use DrevOps\PhpTui\Block\Tree;
use DrevOps\PhpTui\CancelException;
use DrevOps\PhpTui\Derive\Derive;
use DrevOps\PhpTui\Field\Capability\ExternalEditCapableInterface;
use DrevOps\PhpTui\Field\Capability\QueryOptionsCapableInterface;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Handler\Context;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Command;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyMap;
use DrevOps\PhpTui\Input\KeyMapManager;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Input\KeyParser;
use DrevOps\PhpTui\InterruptException;
use DrevOps\PhpTui\Primitive\Element\PrimitiveElementsInterface;
use DrevOps\PhpTui\Primitive\ProgressReporter;
use DrevOps\PhpTui\Primitive\Status;
use DrevOps\PhpTui\Screen\Layout\DefaultLayout;
use DrevOps\PhpTui\Screen\Layout\LayoutInterface;
use DrevOps\PhpTui\Screen\Layout\LayoutName;
use DrevOps\PhpTui\Screen\Layout\LayoutNameInterface;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Screen\Layout\RegionNameInterface;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Terminal\Box;
use DrevOps\PhpTui\Terminal\Terminal;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\Capability\DimCapableInterface;
use DrevOps\PhpTui\Theme\Capability\OccupyCapableInterface;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Translation\Translator;

/**
 * Drives one screen through a terminal session.
 *
 * The controller assembles the screen around a panel and opens the terminal.
 * It then loops until the form ends: draw the screen, read a key, pass the key
 * to the router, draw again.
 *
 * 4 kinds of key are handled here and never reach the router, because none of
 * them acts on a block. A button press ends the form or closes the dialog it
 * belongs to. Activating work runs it against the terminal a step at a time.
 * Leaving concerns the session, not anything in it. The wheel moves the region
 * holding the cursor.
 *
 * A panel knows about none of the 4, and a block never learns where it is
 * drawn. The cooperative repaint between 2 steps of the work therefore belongs
 * to the owner of the terminal.
 *
 * The trail, the keys, the buttons that end the form and the dialog a modal
 * panel is drawn on belong to the session and live on the screen. A form
 * declaration outlives the session driving it, so furniture written into the
 * panel tree would reach the next session.
 *
 * Every answer taken re-settles the form: rows that follow the answers resolve
 * again, computed values recompute, conditions decide which fields are present
 * and the rules that write a value re-apply. A dependent row therefore appears
 * when its condition holds, as it does with no screen.
 *
 * A live session, set up with live(), waits for a key for a fixed interval and
 * runs a tick callback each time the wait times out. The screen is redrawn
 * after the tick when the frame changed, and at the new size when the terminal
 * was resized. Streams set with streams() wake the wait when they have output,
 * and their callbacks run before the next frame is drawn.
 *
 * A callback set with fit() is given the room the panel is drawn into before
 * the first frame, and again after each resize, so no frame is drawn before
 * content can be sized to it.
 *
 * The suspend key detaches the session: the terminal is restored and the
 * process stops, handing the shell its prompt. Continued in the foreground,
 * the session re-attaches and redraws from its current state. Continued in the
 * background, it stays detached and keeps ticking until the shell brings it
 * back.
 *
 * A caller sees only how the session ends. Finishing it returns the answers,
 * abandoning it raises {@see \DrevOps\PhpTui\CancelException}, and the
 * interrupt key raises {@see \DrevOps\PhpTui\InterruptException}, so partial
 * answers are never mistaken for a completed form. Closing it through
 * {@see \DrevOps\PhpTui\Screen\Session} returns the answers with the result it
 * closed with.
 *
 * @package DrevOps\PhpTui\Screen
 */
class ScreenController {


  /**
   * The rules a frame spends on the border it is drawn in, top and bottom.
   */
  protected const int FRAME_RULES = 2;

  /**
   * The rows a dialog spends on its title and on the space under its contents.
   */
  protected const int DIALOG_RULES = 2;

  /**
   * The share of the screen's width a dialog leaves clear on each side.
   */
  protected const int DIALOG_INSET = 8;

  /**
   * The most bytes of a paste taken in 1 read.
   */
  protected const int PASTE_BYTES = 4096;

  /**
   * The milliseconds a live session waits for a key before it ticks.
   */
  public const int INTERVAL = 250;

  /**
   * The screen the panel is drawn on.
   */
  protected Screen $screen;

  /**
   * The region of that screen the form itself is drawn in.
   */
  protected RegionNameInterface $body;

  /**
   * What puts the standard furniture on a screen.
   */
  protected Assembler $assembler;

  /**
   * The screen a field's help is drawn on instead.
   */
  protected Screen $overlay;

  /**
   * What each key press is handed to.
   */
  protected KeyRouter $router;

  /**
   * What draws a screen.
   */
  protected ScreenRenderer $renderer;

  /**
   * The trail of panels entered to get where the cursor is.
   */
  protected Breadcrumb $breadcrumb;

  /**
   * The keys that apply right now.
   */
  protected Legend $legend;

  /**
   * The buttons that end the form.
   */
  protected Actions $actions;

  /**
   * The help of the field offering it, drawn while it is showing.
   */
  protected Markup $help;

  /**
   * What keeps the row the cursor is on inside the space its region has.
   */
  protected Scroller $scroller;

  /**
   * The bindings the whole screen answers to.
   */
  protected KeyMap $keys;

  /**
   * What resolves the answers the form opens on, and settles them again after.
   */
  protected Collector $collector;

  /**
   * Passes text to the user's external editor.
   */
  protected ExternalEditor $externalEditor;

  /**
   * The terminal, for as long as the session is running.
   */
  protected ?Terminal $terminal = NULL;

  /**
   * What reads the terminal's bytes as keys, once the session has started.
   */
  protected ?KeyParser $parser = NULL;

  /**
   * How each answer came to be, keyed by field id.
   *
   * @var array<string,\DrevOps\PhpTui\Answers\Provenance>
   */
  protected array $provenance = [];

  /**
   * Which fields are there at all, keyed by field id.
   *
   * @var array<string,bool>
   */
  protected array $active = [];

  /**
   * The dialogs standing open, with the answers each was opened over.
   *
   * @var list<array{panel:\DrevOps\PhpTui\Block\Panel,screen:\DrevOps\PhpTui\Screen\Screen,values:array<string,mixed>,provenance:array<string,\DrevOps\PhpTui\Answers\Provenance>}>
   */
  protected array $dialogs = [];

  /**
   * Whether the row the cursor is on is kept in sight.
   */
  protected bool $isFollowing = TRUE;

  /**
   * The narrowest terminal the frame can be read in, once it was measured.
   */
  protected ?int $minimumWidth = NULL;

  /**
   * Whether the session has ended.
   */
  protected bool $isDone = FALSE;

  /**
   * Whether the form was abandoned rather than finished.
   */
  protected bool $isCancelled = FALSE;

  /**
   * Whether the session ended on the interrupt key.
   */
  protected bool $isInterrupted = FALSE;

  /**
   * What the session was closed with, handed back on the answers.
   */
  protected mixed $result = NULL;

  /**
   * The handle caller code ends the session through.
   */
  protected Session $session;

  /**
   * What decides whether the quit key ends the session.
   *
   * NULL when the quit key ends it without asking.
   *
   * @var (\Closure(\DrevOps\PhpTui\Answers\Answers, \DrevOps\PhpTui\Screen\Session): bool)|null
   */
  protected ?\Closure $confirmQuit = NULL;

  /**
   * What runs each time a live session's wait for a key times out.
   *
   * NULL when the session redraws only on a key.
   *
   * @var (\Closure(int, \DrevOps\PhpTui\Screen\Size): void)|null
   */
  protected ?\Closure $tick = NULL;

  /**
   * The milliseconds a live session waits for a key before it ticks.
   */
  protected int $interval = self::INTERVAL;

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
  protected ?\Closure $hinter = NULL;

  /**
   * What builds the theme again for a new terminal width.
   *
   * NULL keeps the theme the session started with.
   *
   * @var (\Closure(int): \DrevOps\PhpTui\Theme\ThemeInterface)|null
   */
  protected ?\Closure $relayout = NULL;

  /**
   * What runs each time a frame reaches the terminal.
   *
   * NULL runs nothing.
   *
   * @var (\Closure(array<string,list<string>>): void)|null
   */
  protected ?\Closure $observer = NULL;

  /**
   * The lines each region of the frontmost screen drew in the last frame.
   *
   * @var array<string,list<string>>
   */
  protected array $regions = [];

  /**
   * The streams the session wakes on beside the keyboard.
   */
  protected Streams $streams;

  /**
   * The ticks a live session has run so far.
   */
  protected int $ticks = 0;

  /**
   * When the next tick is due, as a monotonic time in nanoseconds.
   */
  protected int $due = 0;

  /**
   * Whether the session has handed the terminal back to the shell.
   *
   * A detached session draws nothing and reads no key, but keeps ticking.
   */
  protected bool $isDetached = FALSE;

  /**
   * Construct a controller.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel the screen starts in: the tree a form declares.
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme every block draws through.
   * @param array<string,mixed> $supplied
   *   Values supplied for its fields, keyed by field id.
   * @param \DrevOps\PhpTui\Input\KeyMap|null $keys
   *   The bindings the whole screen answers to, or NULL for the default preset.
   * @param \DrevOps\PhpTui\Screen\Collector|null $collector
   *   What resolves the answers the form opens on, or NULL for one that reuses
   *   no behaviour and applies no rules once they have settled.
   * @param \DrevOps\PhpTui\Handler\Context $context
   *   The run this session belongs to.
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutNameInterface|string $layout
   *   The layout name or class the screen is arranged by.
   * @param \DrevOps\PhpTui\Theme\Border $border
   *   The frame drawn around every region at once.
   * @param bool $isClearingOnExit
   *   Whether the screen is cleared as the session ends.
   * @param bool $isFooterShown
   *   Whether the keys that apply right now are advertised at all.
   * @param string $banner
   *   What is shown before the form, dismissed by any key; empty opens straight
   *   onto the first frame.
   * @param string $version
   *   The version shown under that banner.
   * @param \DrevOps\PhpTui\Screen\ExternalEditor|null $external_editor
   *   Passes text to the user's external editor, or NULL for one that launches
   *   whatever the environment names.
   * @param list<array{region:string,block:\DrevOps\PhpTui\Block\BlockInterface,tail:bool}> $placements
   *   Blocks of the consumer's own, each named against the region it goes in
   *   and the end of that region's run it packs from.
   * @param array<string,\DrevOps\PhpTui\Screen\Axis> $flows
   *   The direction a region runs its blocks, keyed by region name, where the
   *   consumer states one other than the layout's.
   */
  public function __construct(
    protected Panel $panel,
    protected ThemeInterface $theme,
    protected array $supplied = [],
    ?KeyMap $keys = NULL,
    ?Collector $collector = NULL,
    protected Context $context = new Context(),
    protected LayoutNameInterface|string $layout = LayoutName::Default,
    protected Border $border = Border::None,
    protected bool $isClearingOnExit = TRUE,
    protected bool $isFooterShown = TRUE,
    protected string $banner = '',
    protected string $version = '',
    ?ExternalEditor $external_editor = NULL,
    array $placements = [],
    array $flows = [],
  ) {
    $this->keys = $keys ?? KeyMapManager::create();
    $this->collector = $collector ?? new Collector();
    $this->externalEditor = $external_editor ?? new ExternalEditor();
    $this->scroller = new Scroller();
    $this->renderer = new ScreenRenderer($theme, $border);
    $this->streams = new Streams();
    $this->session = new Session($this->close(...));

    $this->assembler = new Assembler();
    $this->screen = $this->assembler->assemble($panel, $this->layout);
    $this->furnish($placements, $flows);
    $arranged = $this->screen->regionLayout();
    // The assembler throws for a layout with no region for the form, so one
    // always exists here.
    $this->body = $arranged->furnishes(Furniture::Body) ?? RegionName::Content;

    // A layout that keeps no place for a piece still gets a live instance.
    // The trail and the keys track the session and are never drawn.
    $this->breadcrumb = $this->furniture($arranged->furnishes(Furniture::Trail), Breadcrumb::class) ?? new Breadcrumb($panel->titleText());
    $this->legend = $this->furniture($arranged->furnishes(Furniture::Keys), Legend::class) ?? (new Legend())->advertise($panel->bindings(), ...$panel->hints());

    $placed = $this->furniture($this->body, Actions::class);
    // A form that hides its buttons still holds a live pair, so a refusal to
    // end the form has a block to be reported on.
    $this->actions = $placed ?? $this->assembler->actions($panel->buttonPair());
    $this->help = (new Markup('screen-help', ''))->border();
    $this->overlay = $this->helpScreen();

    $this->equip();

    $this->router = (new KeyRouter($panel))->bind($this->keys);

    // The buttons are drawn beside the panel, not among its rows, so the
    // router is given them for the cursor to reach.
    if ($placed instanceof Actions) {
      $this->router->furnish($panel, $placed);
    }

    $this->seed();
  }

  /**
   * Make the session live: redraw on a timer as well as on a key.
   *
   * The session waits for a key for the interval, and runs the tick each time
   * the wait times out or a resize interrupts it. A key or a watched stream
   * ends the wait early without restarting the interval, so the tick still
   * runs once per interval.
   *
   * @param \Closure(int, \DrevOps\PhpTui\Screen\Size): void $tick
   *   What runs on each timeout, given the number of ticks so far, counted
   *   from 1, and the space the current panel is drawn into. It changes the
   *   blocks it holds, and the screen redraws after it.
   * @param int $interval
   *   The milliseconds to wait for a key before ticking, at least 1.
   *
   * @return $this
   *   The controller.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the interval is below 1 millisecond.
   */
  public function live(\Closure $tick, int $interval = self::INTERVAL): static {
    $this->tick = $tick;
    $this->interval = self::validInterval($interval);

    return $this;
  }

  /**
   * Check a live session's tick interval.
   *
   * @param int $interval
   *   The milliseconds to wait for a key before ticking.
   *
   * @return int
   *   The interval.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the interval is below 1 millisecond.
   */
  public static function validInterval(int $interval): int {
    if ($interval < 1) {
      throw new FormException(Translator::t('The tick interval must be at least 1 millisecond.'));
    }

    return $interval;
  }

  /**
   * Set what sizes content to the room the panel is drawn into.
   *
   * The callback runs once before the first frame is drawn, and again each
   * time the session finds the terminal at a new size. The size it is given
   * is the one a tick would be given at that moment.
   *
   * @param \Closure(\DrevOps\PhpTui\Screen\Size): void $fit
   *   What runs, given the space the current panel is drawn into. It changes
   *   the blocks it holds, and the next frame draws them.
   *
   * @return $this
   *   The controller.
   */
  public function fit(\Closure $fit): static {
    $this->fit = $fit;

    return $this;
  }

  /**
   * Set what chooses the hints the footer advertises.
   *
   * The provider runs on every frame the footer is drawn, given the hints the
   * session would advertise there, and returns the hints to advertise instead.
   * It never runs when the footer is off.
   *
   * @param \Closure(list<\DrevOps\PhpTui\Input\Hint>): list<\DrevOps\PhpTui\Input\Hint> $hints
   *   The provider.
   *
   * @return $this
   *   The controller.
   */
  public function hints(\Closure $hints): static {
    $this->hinter = $hints;

    return $this;
  }

  /**
   * Set what builds the theme again when the terminal changes width.
   *
   * Without it, a resized live session re-reads the height and places the
   * frame again, but keeps the width the theme was built for.
   *
   * @param \Closure(int): \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   What builds the theme for a terminal of the given columns.
   *
   * @return $this
   *   The controller.
   */
  public function relayout(\Closure $theme): static {
    $this->relayout = $theme;

    return $this;
  }

  /**
   * Set what runs each time a frame reaches the terminal.
   *
   * The observer is given the lines each region of the frontmost screen drew
   * in that frame, keyed by region name, inside the region's own edges. With a
   * dialog open, the frontmost screen is the dialog's. A frame that draws no
   * screen, such as the banner or the notice that the terminal is too small,
   * gives an empty map.
   *
   * @param \Closure(array<string,list<string>>): void $observer
   *   The observer.
   *
   * @return $this
   *   The controller.
   */
  public function observe(\Closure $observer): static {
    $this->observer = $observer;

    return $this;
  }

  /**
   * Set the streams the session wakes on beside the keyboard.
   *
   * A session with streams to watch waits on them even when it is not live,
   * and redraws after a stream's callback when the frame changed. The
   * registry is read on every wait, so a stream watched or unwatched while the
   * session runs applies from the next one.
   *
   * @param \DrevOps\PhpTui\Screen\Streams $streams
   *   The registry.
   *
   * @return $this
   *   The controller.
   */
  public function streams(Streams $streams): static {
    $this->streams = $streams;

    return $this;
  }

  /**
   * Ask before the quit key ends the session.
   *
   * The confirmation runs when the quit key would end the session, never when
   * it closes a dialog. It returns TRUE to leave now and FALSE to stay, and
   * may end the session itself through the session handle, with a result.
   *
   * @param \Closure(\DrevOps\PhpTui\Answers\Answers, \DrevOps\PhpTui\Screen\Session): bool $ask
   *   What decides, given the answers as they stand and the session.
   *
   * @return $this
   *   The controller.
   */
  public function confirmQuit(\Closure $ask): static {
    $this->confirmQuit = $ask;

    return $this;
  }

  /**
   * Run the session against a terminal until the form ends.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal.
   *
   * @return \DrevOps\PhpTui\Answers\Answers
   *   The collected answers.
   *
   * @throws \DrevOps\PhpTui\InterruptException
   *   When the session was aborted with the interrupt key.
   * @throws \DrevOps\PhpTui\CancelException
   *   When the form was abandoned through its cancel button.
   */
  public function run(Terminal $terminal): Answers {
    $parser = new KeyParser();
    $this->parser = $parser;
    $this->terminal = $terminal;
    $this->isDetached = FALSE;
    $terminal->setup($this->wash());

    $tick = $this->tick;

    try {
      $this->welcome($terminal, $parser);

      // A session that ends on the banner never opens the form, so there is no
      // frame to fit and no row to load.
      if (!$this->isDone && !$this->isInterrupted) {
        // The fit precedes the fetch, which draws a frame while it loads.
        $this->open($terminal);

        // The session start opens the outermost panel, not a key, so the rows
        // it is owed are fetched before the first frame is read.
        $this->fetch();
      }

      $this->ticks = 0;
      $shown = NULL;
      $this->due = $this->due();

      while (!$this->isDone && !$this->isInterrupted) {
        if ($this->isDetached) {
          $this->rest($terminal);
          $shown = NULL;

          continue;
        }

        $shown = $this->paint($shown);
        $streams = $this->streams->open();

        if ($tick instanceof \Closure || $streams !== []) {
          // Idempotent, so a stream watched after the session started is
          // covered too.
          $terminal->watchResize();
          $wake = $terminal->wait($this->remaining(), $streams);

          // Checked whether or not a key is waiting, so a resize is laid out
          // before the next key is handled. A resized terminal reflows what it
          // shows, so the next frame is drawn even if it matches the last one.
          if ($terminal->remeasure()) {
            $this->resize($terminal);
            $shown = NULL;
          }

          $this->streams->dispatch($wake->streams);

          if (!$wake->isInputReady) {
            $this->advance($terminal, $wake->streams);

            continue;
          }
        }

        $shown = NULL;
        $bytes = $parser->isPasting() ? $terminal->read(self::PASTE_BYTES) : $terminal->read();

        // An empty read means the input is exhausted - the scripted keys ran
        // out, or the stream closed. Stop rather than spin on the same frame.
        if ($bytes === '') {
          break;
        }

        $this->consume($terminal, $parser, $bytes);
      }
    }
    finally {
      // The fields outlive the session, and an open one holds what was typed.
      foreach (Tree::fields($this->panel) as $field) {
        $field->close();
      }

      // A detached session already restored the terminal, and clearing now
      // would wipe the shell's screen.
      if (!$this->isDetached) {
        $terminal->unwatchResize();

        // The shell would run what is left of a paste as commands.
        $terminal->discard();
        $terminal->restore();

        // An abort always leaves a clean screen, even where a consumer opted
        // out of the clear for a session that ends normally.
        if ($this->isClearingOnExit || $this->isInterrupted) {
          $terminal->clear();
        }
      }
    }

    if ($this->isInterrupted) {
      throw new InterruptException('The interactive session was interrupted.');
    }

    if ($this->isCancelled) {
      throw new CancelException('The interactive session was cancelled.');
    }

    return $this->answers()->withResult($this->result);
  }

  /**
   * When the next tick is due.
   *
   * @return int
   *   The monotonic time in nanoseconds, 1 interval from now.
   */
  protected function due(): int {
    return self::now() + $this->interval * 1000000;
  }

  /**
   * The time left until the next tick is due.
   *
   * @return int
   *   The time in microseconds, 0 once the tick is due.
   */
  protected function remaining(): int {
    return max(0, intdiv($this->due - self::now(), 1000));
  }

  /**
   * Run the tick once it is due, after a wait that ended with no key.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal the room is measured against.
   * @param array<array-key, resource> $woken
   *   The streams that ended the wait, empty when it timed out.
   */
  protected function advance(Terminal $terminal, array $woken): void {
    // A stream that writes more often than the interval wakes every wait
    // before it times out, so the tick also runs once it is due.
    if ($woken !== [] && self::now() < $this->due) {
      return;
    }

    if ($this->tick instanceof \Closure) {
      ($this->tick)(++$this->ticks, $this->size($terminal));
    }

    $this->due = $this->due();
  }

  /**
   * The space the current panel is drawn into.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal.
   *
   * @return \DrevOps\PhpTui\Screen\Size
   *   The size: every row the panel may fill, and the columns blocks lay out
   *   to.
   */
  protected function size(Terminal $terminal): Size {
    $rows = $this->renderer->space($this->screen->in($this->body), $this->panel, $this->bodyRows($this->rows($terminal)));

    return new Size($this->theme->contentWidth(), $rows);
  }

  /**
   * The monotonic time.
   *
   * @return int
   *   The time in nanoseconds.
   */
  protected static function now(): int {
    return (int) hrtime(TRUE);
  }

  /**
   * Send every key in one read where it belongs.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal.
   * @param \DrevOps\PhpTui\Input\KeyParser $parser
   *   What reads keys out of the bytes the terminal delivers.
   * @param string $bytes
   *   The bytes the read delivered.
   */
  protected function consume(Terminal $terminal, KeyParser $parser, string $bytes): void {
    // A terminal too small for the frame shows a notice instead of the form,
    // so every key except the one that leaves is dropped.
    $guarded = $this->guard($terminal) !== '';

    foreach ($this->joined($parser->parse($bytes)) as $key) {
      // The interrupt aborts from anywhere, including inside an open field,
      // so it is handled before routing. The answers stay as they stand.
      if ($key->is(KeyName::Interrupt)) {
        $this->isInterrupted = TRUE;

        return;
      }

      // The session can end on an earlier key in this read, or in a stream
      // callback that ran before the read, so the keys left are dropped.
      if ($this->isDone) {
        break;
      }

      // Keys after the suspend key in the same read were typed at a screen
      // about to be suspended, so they are dropped.
      if ($key->is(KeyName::Suspend)) {
        $this->suspend($terminal);

        break;
      }

      if ($guarded && !$this->quits($key)) {
        continue;
      }

      if ($this->picks($key)) {
        $this->query();
      }

      $this->handle($key);
    }

    // A detached session keeps its pending query for the first read after it
    // re-attaches, since querying draws the frame.
    if ($this->isDetached) {
      return;
    }

    // More of the paste is waiting, so the text is not a complete query yet.
    if ($parser->isPasting() && $terminal->wait(0)->isInputReady) {
      return;
    }

    // The source is queried once per read, not once per key, so a burst of
    // typing or a paste costs 1 call.
    $this->query();
  }

  /**
   * The keys of 1 read, with each run of pasted characters as 1 key.
   *
   * An editor reads its whole text again for each key, so a long paste typed
   * by character would hold the session.
   *
   * @param list<\DrevOps\PhpTui\Input\Key> $keys
   *   The keys.
   *
   * @return list<\DrevOps\PhpTui\Input\Key>
   *   The keys.
   */
  protected function joined(array $keys): array {
    $joined = [];
    $pasted = '';

    foreach ($keys as $key) {
      if ($key->isPasted) {
        $pasted .= $key->char;

        continue;
      }

      if ($pasted !== '') {
        $joined[] = Key::pasted($pasted);
        $pasted = '';
      }

      $joined[] = $key;
    }

    if ($pasted !== '') {
      $joined[] = Key::pasted($pasted);
    }

    return $joined;
  }

  /**
   * Whether a key acts on the rows an open row's query found.
   *
   * Such a key acts on the rows for the text typed before it, and that text
   * can arrive in the same read.
   *
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key.
   *
   * @return bool
   *   TRUE when it takes, marks or moves between rows.
   */
  protected function picks(Key $key): bool {
    $open = $key->isPasted ? NULL : $this->editing();
    $actions = [
      Action::Accept,
      Action::Complete,
      Action::MoveDown,
      Action::MoveUp,
      Action::SelectAll,
      Action::SelectNone,
      Action::Toggle,
    ];

    return $open instanceof Field && in_array($open->bindings()->action($key), $actions, TRUE);
  }

  /**
   * Lay the frame out again for a terminal that changed size.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal, already reporting its new size.
   */
  protected function resize(Terminal $terminal): void {
    if ($this->relayout instanceof \Closure) {
      $this->theme = ($this->relayout)($terminal->columns());
      $this->renderer = new ScreenRenderer($this->theme, $this->border);
      // The rows were measured against the old width.
      $this->minimumWidth = NULL;
    }

    // Fitted after the theme is rebuilt, so the size carries the new width.
    $this->refit($terminal);
  }

  /**
   * Lay the first frame out for the terminal as it stands now.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal.
   */
  protected function open(Terminal $terminal): void {
    // The banner waits for a key, so the terminal can be resized before the
    // first frame.
    if ($terminal->remeasure()) {
      $this->resize($terminal);

      return;
    }

    $this->refit($terminal);
  }

  /**
   * Give the room the panel is drawn into to what sizes content to it.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal the room is measured against.
   */
  protected function refit(Terminal $terminal): void {
    if ($this->fit instanceof \Closure) {
      ($this->fit)($this->size($terminal));
    }
  }

  /**
   * Stop the process and hand the terminal to the shell until it comes back.
   *
   * Where the process cannot be suspended, the key does nothing.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal.
   */
  protected function suspend(Terminal $terminal): void {
    if (!$terminal->isSuspendable()) {
      return;
    }

    $this->detach($terminal);
    $terminal->suspend();

    if ($terminal->reclaim()) {
      $this->attach($terminal);
    }
  }

  /**
   * Wait while detached, then re-attach, or serve the streams and the tick.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal.
   */
  protected function rest(Terminal $terminal): void {
    $woken = $terminal->idle($this->remaining(), $this->streams->open());
    $this->streams->dispatch($woken);

    if ($terminal->reclaim()) {
      $this->attach($terminal);

      return;
    }

    $this->advance($terminal, $woken);
  }

  /**
   * Leave the alternate screen and restore the terminal modes.
   *
   * The session keeps its state, and keeps running.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal.
   */
  protected function detach(Terminal $terminal): void {
    $terminal->unwatchResize();
    $terminal->discard();
    // The end of a paste can be in the input just dropped.
    $this->parser?->reset();
    $terminal->restore();
    $this->isDetached = TRUE;
  }

  /**
   * Set the terminal up again after detach(), for a redraw from current state.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal.
   */
  protected function attach(Terminal $terminal): void {
    $terminal->setup($this->wash());
    // Cleared before the steps that can throw, so the teardown restores the
    // terminal that setup() took.
    $this->isDetached = FALSE;

    // The terminal may have been resized while the shell held it.
    if ($terminal->remeasure()) {
      $this->resize($terminal);
    }
  }

  /**
   * Send one key where it belongs.
   *
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key.
   */
  public function handle(Key $key): void {
    if ($key->isPasted) {
      $open = $this->router->isShowingHelp() ? NULL : $this->editing();

      // Pasted text is typed into an editor or dropped. It never answers a
      // choice, moves the cursor or runs a command.
      if (!$open instanceof Field || !$open->isConsumingText()) {
        return;
      }

      if ($open->type() !== FieldType::Textarea) {
        $key = Key::pasted(str_replace(["\n", "\t"], ' ', (string) $key->char));
      }
    }

    // Any key dismisses help, so the router receives it before any other
    // handling.
    if ($this->router->isShowingHelp()) {
      $this->router->handle($key);

      return;
    }

    if ($this->quits($key)) {
      $this->leave();

      return;
    }

    // The wheel scrolls the view and not the cursor, so the key is consumed
    // here and the cursor row is unchanged.
    if ($this->wheeled($key)) {
      return;
    }

    // Any other key can move the cursor or a tracked line, so following is
    // enabled again.
    $this->isFollowing = TRUE;

    // Only the navigation scope carries commands, so an open field's keys
    // never run one.
    $command = $this->router->bindings()->command($key);

    if ($command instanceof Command) {
      ($command->handler)($this->answers(), $this->session);

      return;
    }

    $focused = $this->router->focused();

    if ($focused instanceof Actions && $this->pressed($focused, $key)) {
      return;
    }

    if ($focused instanceof Progress && $this->activates($key)) {
      $this->work($focused);

      return;
    }

    // $open is read before the key is routed. A row open before the key and
    // settled after it has just had its answer taken.
    $open = $this->editing();

    $this->router->handle($key);

    $this->handoff($open);
    $this->stamp($open);
    $this->synchronize();
    $this->fetch();
  }

  /**
   * The answers as they stand: the values of the fields that are there.
   *
   * A field a condition hides keeps the value it settled on, so the value is
   * intact if the condition is satisfied again. The field contributes no
   * answer, the same as in a collection with no screen.
   *
   * @return \DrevOps\PhpTui\Answers\Answers
   *   The answers, each describing the question it answers.
   */
  public function answers(): Answers {
    $values = [];
    $provenance = [];

    foreach (Tree::fields($this->panel) as $field) {
      if (!($this->active[$field->id()] ?? FALSE)) {
        continue;
      }

      $values[$field->id()] = $field->value();

      if (isset($this->provenance[$field->id()])) {
        $provenance[$field->id()] = $this->provenance[$field->id()];
      }
    }

    return Answers::forTree($this->panel, $values, $provenance);
  }

  /**
   * Whether the form was abandoned rather than finished.
   *
   * @return bool
   *   TRUE when the cancel button ended it.
   */
  public function isCancelled(): bool {
    return $this->isCancelled;
  }

  /**
   * Whether the session ended on the interrupt key.
   *
   * @return bool
   *   TRUE when it did.
   */
  public function isInterrupted(): bool {
    return $this->isInterrupted;
  }

  /**
   * What is drawn before the first frame, if anything is.
   *
   * @return string
   *   The frame, empty when the session opens straight onto the form.
   */
  protected function opening(): string {
    if ($this->banner === '') {
      return '';
    }

    return implode("\n", $this->pieces()->renderBanner(Ansi::sanitize($this->banner), Ansi::sanitize($this->version))) . "\n\n" . Translator::t('Press any key to continue...');
  }

  /**
   * What is drawn instead of the frame when the terminal cannot hold it.
   *
   * Only a frame that takes the whole terminal can need more columns or rows
   * than the terminal has. A frame that takes what it needs is read by
   * scrolling, however little space there is.
   *
   * The notice is centred, not anchored where the frame would be. The anchor
   * places content on a screen the frame fits, and this screen is not one.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal.
   *
   * @return string
   *   The notice, empty when the frame is drawn as it is.
   */
  protected function guard(Terminal $terminal): string {
    $occupancy = $this->occupancy();

    if (!$occupancy instanceof OccupyCapableInterface || !$occupancy->isFullscreen()) {
      return '';
    }

    $columns = $this->narrowest($occupancy);
    $rows = $this->shortest($occupancy);

    if ($terminal->columns() >= $columns && $terminal->rows() >= $rows) {
      return '';
    }

    $lines = [
      $this->pieces()->renderStatus(Status::Error, Translator::t('Terminal too small.')),
      Translator::t('Need at least @width x @height - have @w x @h.', [
        '@width' => (string) $columns,
        '@height' => (string) $rows,
        '@w' => (string) $terminal->columns(),
        '@h' => (string) $terminal->rows(),
      ]),
      (new Legend())->advertise($this->router->bindings(), new Hint('quit', Action::Quit))->render($this->theme),
    ];

    $width = Ansi::blockWidth($lines);
    [$top, $left] = Overlay::center($terminal->columns(), $terminal->rows(), $width, count($lines));
    $backdrop = array_fill(0, max(count($lines), $terminal->rows()), str_repeat(' ', max($width, $terminal->columns())));

    return implode("\n", Overlay::composite($backdrop, $lines, $width, $top, $left));
  }

  /**
   * Place a drawn frame within the terminal area.
   *
   * A frame that takes what it needs is drawn where the cursor already is, as
   * anything written to a terminal is. One that takes the whole terminal and
   * then does not fill it - a capped frame, a banner, a help page - is anchored
   * where the theme says, padded with blank space on the sides it leaves.
   *
   * @param string $frame
   *   The drawn frame.
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal.
   *
   * @return string
   *   The placed frame.
   */
  protected function chrome(string $frame, Terminal $terminal): string {
    $occupancy = $this->occupancy();

    if (!$occupancy instanceof OccupyCapableInterface || !$occupancy->isFullscreen()) {
      return $frame;
    }

    $lines = explode("\n", $frame);
    $area_columns = $terminal->columns();
    $area_rows = $terminal->rows();
    $width = Ansi::blockWidth($lines);

    if (count($lines) >= $area_rows && $width >= $area_columns) {
      return $frame;
    }

    [$top, $left] = Overlay::place($area_columns, $area_rows, $width, count($lines), $occupancy->halign(), $occupancy->valign());
    $backdrop = array_fill(0, $area_rows, str_repeat(' ', $area_columns));

    return implode("\n", Overlay::composite($backdrop, $lines, $width, $top, $left));
  }

  /**
   * Show what precedes the form, and wait for the key that dismisses it.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal.
   * @param \DrevOps\PhpTui\Input\KeyParser $parser
   *   What reads keys out of the bytes the terminal delivers.
   */
  protected function welcome(Terminal $terminal, KeyParser $parser): void {
    $opening = $this->opening();

    if ($opening === '') {
      return;
    }

    $terminal->render($this->chrome($opening, $terminal));
    $this->observed([]);

    $bytes = $terminal->read();

    // An empty read means the input is exhausted, so no key can reach the form.
    if ($bytes === '') {
      $this->isDone = TRUE;

      return;
    }

    // Any key dismisses the banner, but the interrupt aborts here as it does
    // anywhere else and never opens the form.
    foreach ($parser->parse($bytes) as $key) {
      if ($key->is(KeyName::Interrupt)) {
        $this->isInterrupted = TRUE;

        return;
      }
    }
  }

  /**
   * Draw the current frame.
   *
   * @param string|null $shown
   *   The frame already on screen, which is not drawn again; NULL draws the
   *   frame whatever it holds.
   *
   * @return string|null
   *   The frame now on screen, or NULL when there is no terminal to draw on.
   */
  protected function paint(?string $shown = NULL): ?string {
    $terminal = $this->terminal;

    // Handling 1 key at a time needs no terminal, so nothing is drawn until a
    // session is running.
    if (!$terminal instanceof Terminal) {
      return NULL;
    }

    $notice = $this->guard($terminal);
    $frame = $notice === '' ? $this->chrome($this->frame($terminal), $terminal) : $notice;

    // Redrawing an unchanged frame on every tick would make an idle screen
    // flicker.
    if ($frame !== $shown) {
      $terminal->render($frame);
      $this->observed($notice === '' ? $this->regions : []);
    }

    return $frame;
  }

  /**
   * Hand the observer the region lines of the frame just drawn.
   *
   * @param array<string,list<string>> $regions
   *   The lines each region drew, keyed by region name.
   */
  protected function observed(array $regions): void {
    if ($this->observer instanceof \Closure) {
      ($this->observer)($regions);
    }
  }

  /**
   * The current frame: the furniture updated, then rendered.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal the frame is sized against.
   *
   * @return string
   *   The frame.
   */
  protected function frame(Terminal $terminal): string {
    $rows = $this->rows($terminal);
    $columns = $this->columns();
    $helping = $this->router->helping();

    // The trail and the keys on offer are read from the router, so they always
    // match the cursor position.
    $this->breadcrumb->trail(...$this->router->trail());
    $this->refresh();

    if ($helping instanceof Field) {
      // Help can run to paragraphs, so it replaces the panel and is not drawn
      // on the row that offers it.
      $this->help->title(Translator::t($helping->labelText()))->body(Translator::t($helping->helpText()));

      return $this->drawn($this->renderer, $this->overlay, $columns, $rows);
    }

    $this->follow($rows);

    $alone = $this->alone();

    if ($alone instanceof Field) {
      return $this->drawn($this->renderer, $this->stage($alone), $columns, $rows);
    }

    $staging = $this->staging();

    if ($staging instanceof Screen) {
      return $this->overlaid($staging, $columns, $rows);
    }

    return $this->drawn($this->renderer, $this->screen, $columns, $rows);
  }

  /**
   * Render a screen and keep the lines each of its regions drew.
   *
   * @param \DrevOps\PhpTui\Screen\ScreenRenderer $renderer
   *   The renderer.
   * @param \DrevOps\PhpTui\Screen\Screen $screen
   *   The screen the terminal shows in front.
   * @param int $columns
   *   The columns it is drawn to.
   * @param int $rows
   *   The rows it is drawn to.
   *
   * @return string
   *   The rendered screen.
   */
  protected function drawn(ScreenRenderer $renderer, Screen $screen, int $columns, int $rows): string {
    $rendered = $renderer->render($screen, $columns, $rows);
    $this->regions = $renderer->regions();

    return $rendered;
  }

  /**
   * The columns a frame is laid out to.
   *
   * The theme is built for a frame of a stated width and lays every row out to
   * it: a right-aligned badge, a rule, a wrapped description. A frame drawn to
   * another width misaligns the rows and the edge, so the width is read from
   * the theme and not computed again here.
   *
   * The theme states the width inside the frame, and the border is drawn
   * around that.
   *
   * @return int
   *   The columns.
   */
  protected function columns(): int {
    return $this->theme->contentWidth() + ($this->border === Border::None ? 0 : ScreenRenderer::CHROME);
  }

  /**
   * The rows a frame is laid out to.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal.
   *
   * @return int
   *   The rows.
   */
  protected function rows(Terminal $terminal): int {
    $occupancy = $this->occupancy();
    $tallest = $occupancy instanceof OccupyCapableInterface ? $occupancy->maxHeight() : 0;

    return $tallest > 0 ? min($terminal->rows(), $tallest) : $terminal->rows();
  }

  /**
   * Move each scrolling surface so the row the cursor is on stays in sight.
   *
   * @param int $rows
   *   The terminal rows.
   */
  protected function follow(int $rows): void {
    // A wheel scroll moves the view away from the cursor, so following stays
    // off until the cursor moves again.
    if (!$this->isFollowing) {
      return;
    }

    foreach ($this->viewports($rows) as [$surface, $total, $row, $height]) {
      // A region pinned to its tail stays there, since scrollTo() would unpin
      // it on every frame the cursor sits inside it.
      if ($surface instanceof Region && $surface->isFollowing()) {
        continue;
      }

      $surface->scrollTo($this->scroller->follow($total, $height, $row, $surface->offset($total, $height))->offset);
    }
  }

  /**
   * Do what the wheel does, if that is what a key is.
   *
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key.
   *
   * @return bool
   *   TRUE when the key was consumed here and is not routed further.
   */
  protected function wheeled(Key $key): bool {
    $bindings = $this->router->current()->bindings();
    $delta = 0;

    if ($bindings->matches($key, Action::ScrollUp)) {
      $delta = -1;
    }
    elseif ($bindings->matches($key, Action::ScrollDown)) {
      $delta = 1;
    }

    if ($delta === 0) {
      return FALSE;
    }

    $this->isFollowing = FALSE;
    $this->scroll($delta);

    return TRUE;
  }

  /**
   * Move the surface the wheel points at by a row, leaving the cursor alone.
   *
   * @param int $delta
   *   The rows to move by: negative towards the top of the contents.
   */
  protected function scroll(int $delta): void {
    $terminal = $this->terminal;

    // A surface scrolls within the space it has, and no terminal reports that
    // space until a session is running.
    if (!$terminal instanceof Terminal) {
      return;
    }

    foreach ($this->viewports($this->rows($terminal)) as [$surface, $total, , $height]) {
      $surface->scrollTo($this->scroller->viewport($surface->offset($total, $height) + $delta, $total, $height)->offset);
    }
  }

  /**
   * The scrolling surface the cursor is on, and what it is showing of what.
   *
   * The wheel scrolls the same surface. A region's rows are counted without
   * the rows it holds in place, since only the rows between them move.
   *
   * @param int $rows
   *   The terminal rows.
   *
   * @return \Generator<int,array{\DrevOps\PhpTui\Screen\Capability\ScrollCapableInterface,int,int,int}>
   *   The surface, the rows its contents come to, the row the cursor is on,
   *   and the rows it was given.
   */
  protected function viewports(int $rows): \Generator {
    $focused = $this->router->focused();

    yield from $this->surfaces($this->router->current()->regionLayout(), $this->content($rows), $focused instanceof BlockInterface ? $focused : NULL);
  }

  /**
   * The scrolling surfaces of a layout, and what each is showing of what.
   *
   * A region holding an inline panel is not a surface itself. The panel's
   * layout is walked in the rows the region leaves it, so each of its
   * scrolling regions follows its own block.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\LayoutInterface $layout
   *   The layout.
   * @param int $room
   *   The rows it is drawn into.
   * @param \DrevOps\PhpTui\Block\BlockInterface|null $of
   *   The focused block, if there is one.
   *
   * @return \Generator<int,array{\DrevOps\PhpTui\Screen\Capability\ScrollCapableInterface,int,int,int}>
   *   The surface, the rows its contents come to, the row the cursor is on,
   *   and the rows it was given.
   */
  protected function surfaces(LayoutInterface $layout, int $room, ?BlockInterface $of): \Generator {
    // A layout whose lines scroll together is 1 surface however many regions
    // it has, so the cursor is followed on the layout.
    if ($layout->isScrolling()) {
      $blocks = array_merge(...array_map(static fn(string $name): array => $layout->named($name)->blocks(), $layout->names()));
      [$total, $row] = $this->located(fn(?BlockInterface $block): array => $this->renderer->reach($layout, $block), $of, $blocks);

      if ($row >= 0) {
        yield [$layout, $total, $row, $room];
      }

      return;
    }

    $depths = $this->renderer->depths($layout, $room);

    foreach ($layout->names() as $name) {
      $region = $layout->named($name);
      $height = $this->renderer->inside($region, $depths[$name] ?? 0);
      $inline = $region->inlinePanel();

      if ($inline instanceof Panel) {
        yield from $this->surfaces($inline->regionLayout(), $this->renderer->spare($region, $inline, $height), $of);

        continue;
      }

      if (!$region->isScrolling()) {
        continue;
      }

      [$total, $row] = $this->located(fn(?BlockInterface $block): array => $this->renderer->extent($layout, $name, $block), $of, $region->blocks());

      // A region holding neither the focused row nor a tracked line stays
      // where it was left.
      if ($row < 0) {
        continue;
      }

      [$start, $end] = $this->renderer->held($region) ?? [0, 0];

      // A row held in place is in sight wherever the region is scrolled to.
      if ($row < $start || $row >= $total - $end) {
        continue;
      }

      yield [$region, $total - $start - $end, $row - $start, max(0, $height - $start - $end)];
    }
  }

  /**
   * The rows a surface comes to, and the row on it to keep in sight.
   *
   * @param \Closure(\DrevOps\PhpTui\Block\BlockInterface|null): array{int,int} $measure
   *   What measures the surface and finds the first row of a block on it.
   * @param \DrevOps\PhpTui\Block\BlockInterface|null $focused
   *   The focused block, if there is one.
   * @param list<\DrevOps\PhpTui\Block\BlockInterface> $blocks
   *   The blocks the surface holds.
   *
   * @return array{int,int}
   *   The rows, and the focused block's first row - or, when the focused block
   *   is not on the surface, the first tracked line of a block on it; -1 when
   *   there is neither.
   */
  protected function located(\Closure $measure, ?BlockInterface $focused, array $blocks): array {
    if ($focused instanceof BlockInterface) {
      [$total, $row] = $measure($focused);

      if ($row >= 0) {
        return [$total, $row];
      }
    }

    foreach ($blocks as $block) {
      $line = $block instanceof TrackCapableInterface ? $block->trackedLine() : NULL;

      if ($line === NULL) {
        continue;
      }

      [$total, $start] = $measure($block);

      // A block that draws nothing is not on the surface.
      if ($start >= 0) {
        return [$total, $start + $line];
      }
    }

    return [0, -1];
  }

  /**
   * The rows the current panel is drawn into.
   *
   * Every entered panel is given the whole of its region, so the depth of the
   * cursor does not change the arithmetic. The outermost panel is the
   * exception: it shares the region with the buttons that end the form.
   *
   * @param int $rows
   *   The terminal rows.
   *
   * @return int
   *   The rows.
   */
  protected function content(int $rows): int {
    return $this->renderer->room($this->screen->in($this->body), $this->panel, $this->bodyRows($rows));
  }

  /**
   * The rows the layout gives the region the form is drawn in.
   *
   * @param int $rows
   *   The terminal rows.
   *
   * @return int
   *   The rows.
   */
  protected function bodyRows(int $rows): int {
    $inside = $this->border === Border::None ? $rows : max(0, $rows - self::FRAME_RULES);

    return $this->renderer->depths($this->screen->regionLayout(), $inside)[$this->body->value] ?? $inside;
  }

  /**
   * Do what a key does on the buttons that end the form.
   *
   * @param \DrevOps\PhpTui\Block\Actions $actions
   *   The buttons.
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key.
   *
   * @return bool
   *   TRUE when the key was consumed here and is not routed further.
   */
  protected function pressed(Actions $actions, Key $key): bool {
    $bindings = $this->router->current()->bindings();

    // The buttons sit on 1 row, so the horizontal keys move between them.
    if ($bindings->matches($key, Action::MoveLeft)) {
      $actions->move(-1);

      return TRUE;
    }

    if ($bindings->matches($key, Action::MoveRight)) {
      $actions->move(1);

      return TRUE;
    }

    if (!$this->activates($key)) {
      return FALSE;
    }

    $this->press($actions);

    return TRUE;
  }

  /**
   * Whether a key selects whatever the cursor is on.
   *
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key.
   *
   * @return bool
   *   TRUE when it does.
   */
  protected function activates(Key $key): bool {
    return $this->router->current()->bindings()->matches($key, Action::Activate);
  }

  /**
   * Whether a key leaves where it is pressed.
   *
   * The key is matched against the bindings that apply right now, not the
   * whole map. While a field is collecting text, the letter that leaves a
   * panel is therefore typed into the field.
   *
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key.
   *
   * @return bool
   *   TRUE when it does.
   */
  protected function quits(Key $key): bool {
    return $this->router->bindings()->matches($key, Action::Quit);
  }

  /**
   * Leave: close the dialog that is open, else end the session.
   *
   * Leaving does not abandon the form: the answers stand as they do on a
   * finished form. A quit confirmation, when one is set, decides whether the
   * session ends.
   */
  protected function leave(): void {
    if ($this->router->current()->isModal()) {
      $this->dismiss(TRUE);

      return;
    }

    if ($this->confirmQuit instanceof \Closure && !($this->confirmQuit)($this->answers(), $this->session)) {
      return;
    }

    $this->close(NULL);
  }

  /**
   * End the session with a result, discarding any dialog that is open.
   *
   * @param mixed $result
   *   The value handed back as the answers' result.
   */
  protected function close(mixed $result): void {
    // A second close in the same key, such as a quit confirmation that closes
    // and then returns TRUE, keeps the first result.
    if ($this->isDone) {
      return;
    }

    while ($this->standing() instanceof Panel) {
      $this->dismiss(TRUE);
    }

    $this->isDone = TRUE;
    $this->result = $result;
  }

  /**
   * End the form, close the dialog, or say why neither can happen yet.
   *
   * @param \DrevOps\PhpTui\Block\Actions $actions
   *   The buttons.
   */
  protected function press(Actions $actions): void {
    $ending = Ending::tryFrom((string) $actions->selected());

    // Inside a dialog the pair closes the dialog and not the form, because
    // the form behind it is still being filled in.
    if ($this->router->current()->isModal()) {
      $this->dismiss($ending === Ending::Cancel);

      return;
    }

    // Abandoning the form is always allowed. Only finishing it checks for
    // fields that still need an answer.
    $owed = $ending === Ending::Cancel ? NULL : $this->owed();

    $actions->refuse($owed);

    if (!$actions->activate()) {
      return;
    }

    $this->isDone = TRUE;
    $this->isCancelled = $ending === Ending::Cancel;
  }

  /**
   * The first field that is owed an answer and has none, and what it says.
   *
   * A field that was never opened never ran its own guard, so an answer that
   * was never given is caught here.
   *
   * @return string|null
   *   The reason, or NULL when every field that is there is answered.
   */
  protected function owed(): ?string {
    foreach (Tree::fields($this->panel) as $field) {
      if (!($this->active[$field->id()] ?? FALSE)) {
        continue;
      }

      $missing = $field->requiredViolation($field->value());

      if ($missing !== NULL) {
        return $missing;
      }
    }

    return NULL;
  }

  /**
   * Run a progress block's work, drawing its indicator as it advances.
   *
   * @param \DrevOps\PhpTui\Block\Progress $progress
   *   The block.
   */
  protected function work(Progress $progress): void {
    $workload = $progress->workload();

    if (!$workload instanceof \Closure) {
      return;
    }

    // The indicator is drawn before the work starts, so the row shows
    // activity from the first blocking step.
    $this->paint();

    $workload(new ProgressReporter(function (?string $label) use ($progress): void {
      $progress->advance(1, $label);
      $this->paint();
    }));
  }

  /**
   * Fetch the rows the current panel is owed, before they are read.
   *
   * A set too large or too slow to hold is fetched when the panel holding it is
   * opened, not when the form starts. The row shows that the set is loading
   * while the call blocks.
   */
  protected function fetch(): void {
    if ($this->collector->load($this->router->current(), $this->paint(...))) {
      $this->resettle();
    }
  }

  /**
   * Ask an open row's source for the rows the query it holds names.
   *
   * A query source is asked again as the typed text changes, unlike a set
   * fetched once. The call is therefore made where the typing is read, not
   * where the panel is opened.
   */
  protected function query(): void {
    $open = $this->editing();
    $editor = $open?->editor();
    $source = $open?->fetcher();

    if (!$editor instanceof QueryOptionsCapableInterface || !$source instanceof \Closure) {
      return;
    }

    $query = $editor->pendingQuery();

    if ($query === NULL) {
      return;
    }

    $editor->beginQuery();
    $this->paint();

    try {
      $rows = Option::resolved($source($query, $this->answered()));
      $editor->applyQuery($query, $rows);
      $open->settleQuery($this->offered($open, $rows));
    }
    catch (\Throwable) {
      // Consumer code that cannot answer must not end a session while the
      // terminal is in raw mode, so the row reports the failure and stays
      // open. The query is remembered so the failing call is not repeated on
      // every frame.
      $editor->failQuery($query, Translator::t('Could not load options.'));
    }
  }

  /**
   * Everything a row has been offered so far, the latest query included.
   *
   * A query returns a slice of a set, not the set, so its rows are added to the
   * rows of earlier queries. A choice made under one query is kept when the
   * next no longer offers it, and its row stays available to measure it
   * against.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param list<\DrevOps\PhpTui\Block\Option> $rows
   *   What the latest query answered.
   *
   * @return array<string,string>
   *   The label of every row offered so far, keyed by its value.
   */
  protected function offered(Field $field, array $rows): array {
    $offered = [];

    foreach ([...$field->optionsList(), ...$rows] as $row) {
      if ($row->type === OptionType::Option) {
        $offered[$row->value] = $row->label;
      }
    }

    return $offered;
  }

  /**
   * Pass what an open field holds to the user's external editor.
   *
   * The field requests the edit and the session performs it. Launching a
   * program means releasing the terminal and taking it back afterwards, which
   * only the session can do.
   *
   * @param \DrevOps\PhpTui\Block\Field|null $open
   *   The field the key reached, if it reached one that was open.
   */
  protected function handoff(?Field $open): void {
    if (!$open instanceof Field) {
      return;
    }

    $editor = $open->editor();

    if (!$editor instanceof ExternalEditCapableInterface || !$editor->isExternalEditRequested()) {
      return;
    }

    $held = $editor->value();
    $terminal = $this->terminal;

    if ($terminal instanceof Terminal) {
      $this->detach($terminal);
    }

    try {
      $edited = $this->externalEditor->edit(is_string($held) ? $held : '');
    }
    finally {
      // Taken back even when the launch throws, so a failed editor cannot
      // leave the terminal in the shell's modes.
      if ($terminal instanceof Terminal) {
        $this->attach($terminal);
      }
    }

    $editor->applyExternalEdit($edited);

    // The returned text is a draft, not an accepted value: the field still
    // has to be accepted before it becomes the answer.
    $open->draft($editor->value());
  }

  /**
   * Record how an answer came to be, once somebody has taken it.
   *
   * Taking an answer stamps it whether or not the answer changed: opening a
   * row and accepting what was there counts as answering it.
   *
   * @param \DrevOps\PhpTui\Block\Field|null $open
   *   The field the key reached, if it reached one that was open.
   */
  protected function stamp(?Field $open): void {
    if (!$open instanceof Field || !$open->isAccepted()) {
      return;
    }

    // Changing a field that computes its answer pins the rule against being
    // recomputed, exactly as supplying a value to it does.
    $this->provenance[$open->id()] = $open->derivation() instanceof Derive ? Provenance::Override : Provenance::Edited;

    // A refusal describes the answers as they stood when the button was
    // pressed, so a change of any kind clears it.
    $this->actions->refuse(NULL);

    $this->resettle();
  }

  /**
   * Keep track of the dialogs that opened and closed while a key was handled.
   *
   * A dialog is entered and left through the same keys as everything else, so
   * the cursor position after the key distinguishes the 2. The position is
   * observed and no key is intercepted, so the router's one rule - inward to
   * whatever binds the key - holds for a dialog too.
   */
  protected function synchronize(): void {
    $current = $this->router->current();

    // The answers behind a dialog are saved on entry, so whatever the dialog
    // does to them can be put back.
    if ($current->isModal() && $this->standing() !== $current) {
      $this->dialogs[] = [
        'panel' => $current,
        'screen' => $this->dress($current),
        'values' => $this->values(),
        'provenance' => $this->provenance,
      ];

      return;
    }

    // A dialog left any other way than through its own buttons is abandoned,
    // so the answers behind it stand as they did when it opened.
    while ($this->dialogs !== [] && $this->standing() !== $current) {
      $this->discard();
    }
  }

  /**
   * Close the dialog that is open, keeping or discarding what it collected.
   *
   * @param bool $discard
   *   Whether the answers go back to what they were when it opened.
   */
  protected function dismiss(bool $discard): void {
    if ($discard) {
      $this->discard();
    }
    else {
      array_pop($this->dialogs);
      $this->resettle();
    }

    $this->router->leave();
  }

  /**
   * Put the answers back as they stood when the open dialog was opened.
   */
  protected function discard(): void {
    $dialog = array_pop($this->dialogs);

    if ($dialog === NULL) {
      // @codeCoverageIgnoreStart
      return;
      // @codeCoverageIgnoreEnd
    }

    $this->restore($dialog['values']);

    $this->provenance = $dialog['provenance'];

    $this->resettle();
  }

  /**
   * The dialog standing open, if one is.
   *
   * @return \DrevOps\PhpTui\Block\Panel|null
   *   The panel it was opened from, or NULL when no dialog is open.
   */
  protected function standing(): ?Panel {
    return $this->dialogs === [] ? NULL : $this->dialogs[count($this->dialogs) - 1]['panel'];
  }

  /**
   * The screen the dialog standing open is drawn on, if one is.
   *
   * @return \DrevOps\PhpTui\Screen\Screen|null
   *   The screen, or NULL when no dialog is open.
   */
  protected function staging(): ?Screen {
    return $this->dialogs === [] ? NULL : $this->dialogs[count($this->dialogs) - 1]['screen'];
  }

  /**
   * Resolve every answer the form opens on.
   *
   * The values a collection with no screen would arrive at are put onto the
   * blocks that hold them. One declaration serves both paths, so a form opens
   * showing what it would have answered headlessly.
   */
  protected function seed(): void {
    [$values, $provenance, $active] = $this->collector->seed($this->panel, $this->supplied, $this->context);

    $this->restore($values);

    $this->provenance = $provenance;
    $this->active = $active;

    $this->settled();
  }

  /**
   * Settle the form again over the answers it now holds.
   *
   * The stages the opening answers went through run again: a row that follows
   * the answers narrows, a computed value recomputes, a condition shows or
   * hides a row and a rule that writes a value re-applies. They run when the
   * answer they read is taken, not at the end of the form.
   */
  protected function resettle(): void {
    [$values, $active] = $this->collector->resettle($this->panel, $this->values(), $this->pinned(), $this->context);

    $this->restore($values);

    $this->active = $active;

    $this->settled();
    // The order matters. The present rows are settled first. The cursor is
    // then moved out of a section that has just gone, and then onto a row of
    // the section it lands in.
    $this->router->resurface();
    $this->router->reframe();
  }

  /**
   * Put each value onto the field whose id it is keyed by.
   *
   * A field with no entry in the map keeps the value it holds.
   *
   * @param array<string,mixed> $values
   *   The values, keyed by field id.
   */
  protected function restore(array $values): void {
    foreach (Tree::fields($this->panel) as $field) {
      if (array_key_exists($field->id(), $values)) {
        $field->hold($values[$field->id()]);
      }
    }
  }

  /**
   * The answers as the blocks hold them, keyed by field id.
   *
   * @return array<string,mixed>
   *   The values.
   */
  protected function values(): array {
    $values = [];

    foreach (Tree::fields($this->panel) as $field) {
      $values[$field->id()] = $field->value();
    }

    return $values;
  }

  /**
   * The answers of the rows that are there, keyed by field id.
   *
   * A condition is measured against these. An absent row answers nothing, so
   * it cannot decide whether another row is present.
   *
   * @return array<string,mixed>
   *   The answers.
   */
  protected function answered(): array {
    $answers = [];

    foreach (Tree::fields($this->panel) as $field) {
      if ($this->active[$field->id()] ?? FALSE) {
        $answers[$field->id()] = $field->value();
      }
    }

    return $answers;
  }

  /**
   * The computed answers that must not be recomputed, keyed by field id.
   *
   * A rule computes an answer until an answer is given over it. Detecting one
   * outside the form counts as answering it, so both pin the rule. Every other
   * computed answer follows its rule.
   *
   * @return array<string,bool>
   *   The pinned map.
   */
  protected function pinned(): array {
    $pinned = [];

    foreach (Tree::fields($this->panel) as $field) {
      if (!$field->derivation() instanceof Derive) {
        continue;
      }

      $provenance = $this->provenance[$field->id()] ?? Provenance::Default;
      $pinned[$field->id()] = $provenance === Provenance::Override || $provenance === Provenance::Detected;
    }

    return $pinned;
  }

  /**
   * Bring the screen into line with the answers that have just settled.
   *
   * Which rows are present and how each answer came to be are facts about the
   * answers, not about any block, so each block is given them whenever they
   * are recomputed.
   *
   * A section's state applies to what it holds. A block is therefore given the
   * result for itself and for every section above it, not for its own rule
   * alone.
   */
  protected function settled(): void {
    $answers = $this->answered();
    $within = Tree::within($this->panel, $answers);

    foreach (Tree::panels($this->panel) as $panel) {
      foreach ($panel->blocks() as $block) {
        if ($block instanceof DependCapableInterface) {
          ($within[spl_object_id($block)] ?? TRUE) ? $block->reveal() : $block->hide();
        }
      }
    }

    foreach (Tree::fields($this->panel) as $field) {
      $provenance = $this->provenance[$field->id()] ?? Provenance::Default;

      // A default answer gets no badge, since badging every untouched row
      // would mark the whole form.
      $field->badge($provenance === Provenance::Default ? '' : $provenance->labelText());
    }
  }

  /**
   * Advertise the keys that apply right now, unless the form says not to.
   */
  protected function refresh(): void {
    if (!$this->isFooterShown) {
      $this->legend->clear();

      return;
    }

    $hints = $this->defaultHints();

    if ($this->hinter instanceof \Closure) {
      $hints = self::validHints(($this->hinter)($hints));
    }

    $this->legend->advertise($this->router->bindings(), ...$hints);
  }

  /**
   * Check what a hint provider returned.
   *
   * @param mixed $hints
   *   The provider's return value.
   *
   * @return list<\DrevOps\PhpTui\Input\Hint>
   *   The hints.
   *
   * @throws \LogicException
   *   When the value is not a list of hints.
   */
  protected static function validHints(mixed $hints): array {
    if (!is_array($hints) || !array_is_list($hints)) {
      throw new \LogicException(sprintf('The hint provider must return a list of %s, got %s.', Hint::class, get_debug_type($hints)));
    }

    foreach ($hints as $hint) {
      if (!$hint instanceof Hint) {
        throw new \LogicException(sprintf('The hint provider must return a list of %s, got a list holding %s.', Hint::class, get_debug_type($hint)));
      }
    }

    return $hints;
  }

  /**
   * What the keys on offer do, in the order they are advertised by default.
   *
   * 2 of them belong to the session and not to any block, so they are added
   * here. Leaving concerns the session, and help describes the question, not
   * whatever is collecting the answer.
   *
   * @return list<\DrevOps\PhpTui\Input\Hint>
   *   The fragments.
   */
  protected function defaultHints(): array {
    $open = $this->editing();
    $hints = $this->router->hints();

    // Quit is never advertised beside an open row's keys, where the same
    // letter is typed text. It is the way out of the session, so a narrow
    // footer drops the other hints first.
    if (!$open instanceof Field) {
      $hints[] = (new Hint('quit', Action::Quit))->keep();
    }

    $asking = $open instanceof Field ? $open : $this->router->focused();

    if ($asking instanceof Field && $asking->helpText() !== '') {
      $hints[] = new Hint('show help', Action::Help);
    }

    return $hints;
  }

  /**
   * The field that is open, if one is.
   *
   * @return \DrevOps\PhpTui\Block\Field|null
   *   The field, or NULL when every row is settled.
   */
  protected function editing(): ?Field {
    $focused = $this->router->focused();

    return $focused instanceof Field && $focused->mode() === Mode::Edit ? $focused : NULL;
  }

  /**
   * The field that has the whole frame to itself, if one has.
   *
   * @return \DrevOps\PhpTui\Block\Field|null
   *   The field, or NULL when the panel is what is drawn.
   */
  protected function alone(): ?Field {
    $focused = $this->editing();

    if (!$focused instanceof Field) {
      return NULL;
    }

    return $focused->renderMode() === RenderMode::Standalone ? $focused : NULL;
  }

  /**
   * The screen a field that takes the whole frame is drawn on.
   *
   * The trail and the keys on offer are the blocks the panel's own screen
   * draws. The session is therefore the same, with 1 row shown instead of a
   * list.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   *
   * @return \DrevOps\PhpTui\Screen\Screen
   *   The screen.
   */
  protected function stage(Field $field): Screen {
    // A field with the frame to itself always reads as trail, editor, keys -
    // whatever arrangement the session behind it uses.
    $screen = (new Screen())->layout(new DefaultLayout());

    $screen->in(RegionName::Header)->add($this->breadcrumb);
    $screen->in(RegionName::Content)->add($field);
    $screen->in(RegionName::Footer)->add($this->legend);

    return $screen;
  }

  /**
   * Draw the open dialog over the screen it was opened from.
   *
   * @param \DrevOps\PhpTui\Screen\Screen $staging
   *   The screen the dialog is drawn on.
   * @param int $columns
   *   The columns the frame is laid out to.
   * @param int $rows
   *   The terminal rows.
   *
   * @return string
   *   The frame.
   */
  protected function overlaid(Screen $staging, int $columns, int $rows): string {
    $modal = $this->router->current();

    // What is behind the dialog is the screen as it was before it opened, the
    // row the dialog was opened from included.
    $modal->leave();
    $behind = explode("\n", $this->renderer->render($this->screen, $columns, $rows));
    $modal->enter();

    $inset = max(2, intdiv($columns, self::DIALOG_INSET));
    $width = max(1, $columns - 2 * $inset);
    $box = explode("\n", $this->dialog($staging, $width, $rows));

    // Only plain text can be sliced by column, and what shows through beside
    // the dialog is sliced on every row it covers.
    $backdrop = array_map(static fn(string $line): string => Box::fit(Ansi::strip($line), $columns), $behind);

    [$top, $left] = Overlay::center($columns, count($backdrop), $width, count($box));

    return implode("\n", Overlay::composite($backdrop, $box, $width, $top, $left, $this->recede(...)));
  }

  /**
   * Draw the dialog itself: its title over what it holds, inside a border.
   *
   * @param \DrevOps\PhpTui\Screen\Screen $staging
   *   The screen the dialog is drawn on.
   * @param int $columns
   *   The columns the dialog is drawn in.
   * @param int $rows
   *   The terminal rows.
   *
   * @return string
   *   The dialog.
   */
  protected function dialog(Screen $staging, int $columns, int $rows): string {
    // A dialog is as tall as what it holds, up to the terminal height: it is
    // read whole, not scrolled like a list.
    $height = min($rows, $this->depth($staging) + self::FRAME_RULES + self::DIALOG_RULES);

    // A dialog needs a visible edge, so a form that draws no frame still
    // draws one around its dialog.
    $renderer = new ScreenRenderer($this->theme, $this->border === Border::None ? Border::Line : $this->border);

    return $this->drawn($renderer, $staging, $columns, $height);
  }

  /**
   * The rows a dialog's contents take, its buttons included.
   *
   * @param \DrevOps\PhpTui\Screen\Screen $staging
   *   The screen the dialog is drawn on.
   *
   * @return int
   *   The rows.
   */
  protected function depth(Screen $staging): int {
    [$rows] = $this->renderer->extent($staging->regionLayout(), RegionName::Content->value);

    return $rows;
  }

  /**
   * The screen a panel drawn over the form is drawn on.
   *
   * A dialog is read as 1 block under its title, whatever arrangement the
   * session behind it uses. Its buttons belong to the session and not to the
   * panel, so they are added beside the panel here and not written into the
   * declared form.
   *
   * @param \DrevOps\PhpTui\Block\Panel $modal
   *   The panel the dialog is.
   *
   * @return \DrevOps\PhpTui\Screen\Screen
   *   The screen.
   */
  protected function dress(Panel $modal): Screen {
    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(RegionName::Header)->add(new Breadcrumb($modal->titleText()));

    $region = $screen->in(RegionName::Content);

    // A message-only dialog shows its description here: the text is its
    // whole content, where an entered panel has rows.
    if ($modal->descriptionText() !== '') {
      $region->add(new Markup($modal->id() . '-description', $modal->descriptionText()));
    }

    $actions = $this->assembler->actions($modal->buttonPair());
    $region->add($modal)->add($actions);
    $this->router->furnish($modal, $actions);

    return $screen;
  }

  /**
   * Recede a run of the backdrop that shows around whatever is drawn over it.
   *
   * @param string $segment
   *   The run.
   *
   * @return string
   *   The receded run.
   */
  protected function recede(string $segment): string {
    return $this->theme instanceof DimCapableInterface ? $this->theme->dim($segment) : $segment;
  }

  /**
   * The wash the whole terminal is filled with, behind everything drawn.
   *
   * @return string|null
   *   The background, or NULL to keep the terminal's own.
   */
  protected function wash(): ?string {
    $occupancy = $this->occupancy();

    return $occupancy instanceof OccupyCapableInterface ? $occupancy->background() : NULL;
  }

  /**
   * The theme, when it says how much of the terminal it takes.
   *
   * @return \DrevOps\PhpTui\Theme\Capability\OccupyCapableInterface|null
   *   The theme, or NULL when it says nothing about the terminal at all.
   */
  protected function occupancy(): ?OccupyCapableInterface {
    return $this->theme instanceof OccupyCapableInterface ? $this->theme : NULL;
  }

  /**
   * The theme, narrowed to the finished pieces the session draws around a form.
   *
   * @return \DrevOps\PhpTui\Primitive\Element\PrimitiveElementsInterface
   *   The theme, able to draw them.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the theme does not implement the elements.
   */
  protected function pieces(): PrimitiveElementsInterface {
    if (!$this->theme instanceof PrimitiveElementsInterface) {
      $elements = PrimitiveElementsInterface::class;

      throw new FormException(Translator::t('@theme cannot draw the session chrome: it does not implement @elements.', [
        '@theme' => $this->theme::class,
        '@elements' => $elements,
      ]));
    }

    return $this->theme;
  }

  /**
   * The narrowest terminal the frame can be read in.
   *
   * Measured once, from the rows the form opens on. A minimum that followed
   * the answers would trigger and clear again as they grew, which would make
   * the screen unusable.
   *
   * @param \DrevOps\PhpTui\Theme\Capability\OccupyCapableInterface $occupancy
   *   What the theme says about the terminal it takes.
   *
   * @return int
   *   The columns.
   */
  protected function narrowest(OccupyCapableInterface $occupancy): int {
    if ($this->minimumWidth !== NULL) {
      return $this->minimumWidth;
    }

    $stated = $occupancy->minWidth();
    $needed = $stated > 0 ? $stated : $this->widest() + ($this->border === Border::None ? 0 : ScreenRenderer::CHROME);
    $widest = $occupancy->maxWidth();

    // A cap states that a narrower frame reads well enough, and a guard
    // asking for more than the cap allows could never be satisfied.
    return $this->minimumWidth = $widest > 0 ? min($needed, $widest) : $needed;
  }

  /**
   * The shortest terminal the frame can be read in.
   *
   * @param \DrevOps\PhpTui\Theme\Capability\OccupyCapableInterface $occupancy
   *   What the theme says about the terminal it takes.
   *
   * @return int
   *   The rows.
   */
  protected function shortest(OccupyCapableInterface $occupancy): int {
    $tallest = $occupancy->maxHeight();

    return $tallest > 0 ? min($occupancy->minHeight(), $tallest) : $occupancy->minHeight();
  }

  /**
   * The widest row the form draws, whatever room it is given to draw it in.
   *
   * @return int
   *   The columns.
   */
  protected function widest(): int {
    $width = 0;

    foreach (Tree::panels($this->panel) as $panel) {
      foreach ($panel->blocks() as $block) {
        // A panel is measured by what it holds rather than by the row it draws,
        // and an entered one draws no row at all.
        if ($block instanceof Panel) {
          continue;
        }

        if ($block instanceof DependCapableInterface && $block->isHidden()) {
          continue;
        }

        $width = max($width, Ansi::blockWidth(explode("\n", $block->render($this->theme))));
      }
    }

    return $width;
  }

  /**
   * Give every field what this session can offer it.
   */
  protected function equip(): void {
    foreach (Tree::fields($this->panel) as $field) {
      $field->handoff($this->externalEditor->isAvailable());
      $field->reuse(...$this->collector->reusable($field->id()));
    }
  }

  /**
   * The screen a field's help is drawn on.
   *
   * The trail and the keys on offer are the same blocks the panel's own screen
   * draws, so showing help changes only the content being read.
   *
   * @return \DrevOps\PhpTui\Screen\Screen
   *   The screen.
   */
  protected function helpScreen(): Screen {
    // Help always reads as trail, card, keys - whatever arrangement the
    // session behind it uses.
    $screen = (new Screen())->layout(new DefaultLayout());

    $screen->in(RegionName::Header)->add($this->breadcrumb);
    $screen->in(RegionName::Content)->add($this->help);
    $screen->in(RegionName::Footer)->add($this->legend);

    return $screen;
  }

  /**
   * Put the consumer's own blocks and flows into the screen's regions.
   *
   * This runs after the assembler, not instead of it. The furniture a session
   * needs is placed first, so a consumer block lands after the trail or the
   * hints its region already holds.
   *
   * @param list<array{region:string,block:\DrevOps\PhpTui\Block\BlockInterface,tail:bool}> $placements
   *   The blocks, each named against the region it goes in.
   * @param array<string,\DrevOps\PhpTui\Screen\Axis> $flows
   *   The direction a region runs its blocks, keyed by region name.
   */
  protected function furnish(array $placements, array $flows): void {
    foreach ($flows as $name => $axis) {
      $this->screen->named((string) $name)->flow($axis);
    }

    foreach ($placements as $placement) {
      $region = $this->screen->named($placement['region']);
      $placement['tail'] ? $region->tail($placement['block']) : $region->add($placement['block']);
    }
  }

  /**
   * A piece of standard furniture the assembler put in a region.
   *
   * @param \DrevOps\PhpTui\Screen\Layout\RegionNameInterface|null $name
   *   The region the layout keeps for it, or NULL when it keeps none.
   * @param class-string<T> $kind
   *   The kind of block it is.
   *
   * @return T|null
   *   The block, or NULL when the screen carries no such piece.
   *
   * @template T of \DrevOps\PhpTui\Block\BlockInterface
   */
  protected function furniture(?RegionNameInterface $name, string $kind): ?object {
    if (!$name instanceof RegionNameInterface) {
      return NULL;
    }

    foreach ($this->screen->in($name)->blocks() as $block) {
      if ($block instanceof $kind) {
        return $block;
      }
    }

    return NULL;
  }

}

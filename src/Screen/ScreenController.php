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
 * Keys travel inward and drawing travels outward, and this is what turns the
 * two into a session: it assembles the screen around a panel, opens the
 * terminal, and then does one thing at a time - draw the screen, read a key,
 * hand it to the router, draw again - until the form ends.
 *
 * Four kinds of key stop here rather than reaching the router, and all four for
 * the same reason: none of them acts on a block. Pressing a button ends the
 * form or closes the dialog it belongs to, activating work runs it against the
 * terminal a step at a time, leaving is about the session rather than about
 * anything in it, and the wheel moves the region the cursor is in. A panel
 * knows about none of them, and a block never learns where it is drawn, so the
 * cooperative repaint between one step of the work and the next belongs to
 * whoever owns the terminal.
 *
 * What it draws around the form - the trail, the keys, the buttons that end it,
 * the dialog a modal panel is drawn on - is the session's own and lives on the
 * screen. One declaration outlives the session driving it, so a session that
 * wrote its furniture into the panel tree would hand the next one a form nobody
 * declared.
 *
 * Every answer taken re-settles the form: rows that follow the answers resolve
 * again, computed values recompute, conditions decide who is there at all and
 * the rules that write a value re-apply - so a dependent row appears the moment
 * its condition holds, exactly as it does with no screen at all.
 *
 * A live session, set up with live(), waits for a key for a fixed interval and
 * runs a tick callback each time the wait times out. The screen is redrawn
 * after the tick when the frame changed, and at the new size when the terminal
 * was resized. Streams set with streams() wake the wait when they have output,
 * and their callbacks run before the next frame is drawn.
 *
 * The suspend key detaches the session: the terminal is restored and the
 * process stops, handing the shell its prompt. Continued in the foreground,
 * the session re-attaches and redraws from its current state. Continued in the
 * background, it stays detached and keeps ticking until the shell brings it
 * back.
 *
 * How the session ends is the whole of what a caller sees: finishing it hands
 * back the answers, abandoning it raises
 * {@see \DrevOps\PhpTui\CancelException}, and the interrupt key raises
 * {@see \DrevOps\PhpTui\InterruptException} - so partial answers are never
 * mistaken for a completed form. Caller code closing it through
 * {@see \DrevOps\PhpTui\Screen\Session} hands back the answers with the result
 * it closed with.
 *
 * @package DrevOps\PhpTui\Screen
 */
class ScreenController {

  /**
   * The region a panel's own rows, and the screen's panel, are drawn in.
   */
  protected const string CONTENT = 'content';

  /**
   * The region the breadcrumb is drawn in.
   */
  protected const string HEADER = 'header';

  /**
   * The region the legend is drawn in.
   */
  protected const string FOOTER = 'footer';

  /**
   * The rules a frame spends on the border it is drawn in, top and bottom.
   */
  protected const int FRAME_RULES = 2;

  /**
   * The rows a dialog spends on its title and on the air under its contents.
   */
  protected const int DIALOG_RULES = 2;

  /**
   * The share of the screen's width a dialog leaves clear on each side.
   */
  protected const int DIALOG_INSET = 8;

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
  protected string $body;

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
   * What hands a passage of text to an editor of the reader's own.
   */
  protected ExternalEditor $externalEditor;

  /**
   * The terminal, for as long as the session is running.
   */
  protected ?Terminal $terminal = NULL;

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
  protected bool $following = TRUE;

  /**
   * The narrowest terminal the frame can be read in, once it was measured.
   */
  protected ?int $minimumWidth = NULL;

  /**
   * Whether the session has ended.
   */
  protected bool $done = FALSE;

  /**
   * Whether the form was abandoned rather than finished.
   */
  protected bool $cancelled = FALSE;

  /**
   * Whether the session ended on the interrupt key.
   */
  protected bool $interrupted = FALSE;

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
  protected bool $detached = FALSE;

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
   * @param string $layout
   *   The layout the screen is arranged by.
   * @param \DrevOps\PhpTui\Theme\Border $border
   *   The frame drawn around every region at once.
   * @param bool $clearOnExit
   *   Whether the screen is cleared as the session ends.
   * @param bool $footer
   *   Whether the keys that apply right now are advertised at all.
   * @param string $banner
   *   What is shown before the form, dismissed by any key; empty opens straight
   *   onto the first frame.
   * @param string $version
   *   The version shown under that banner.
   * @param \DrevOps\PhpTui\Screen\ExternalEditor|null $external_editor
   *   What hands a passage of text to an editor of the reader's own, or NULL
   *   for one that launches whatever the environment names.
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
    protected string $layout = 'default',
    protected Border $border = Border::None,
    protected bool $clearOnExit = TRUE,
    protected bool $footer = TRUE,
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
    $arranged = $this->screen->currentLayout();
    // The assembler refuses a layout with nowhere to draw the form, so by here
    // there is always a region holding it.
    $this->body = $arranged->furnishes(Furniture::Body) ?? self::CONTENT;

    // A layout keeping no place for a piece still gets a live one: the trail
    // and the keys keep tracking the session, they are just never drawn.
    $this->breadcrumb = $this->furniture($arranged->furnishes(Furniture::Trail), Breadcrumb::class) ?? new Breadcrumb($panel->title());
    $this->legend = $this->furniture($arranged->furnishes(Furniture::Keys), Legend::class) ?? (new Legend())->advertise($panel->bindings(), ...$panel->hints());

    $placed = $this->furniture($this->body, Actions::class);
    // A form that hides its buttons still has a live pair to be refused on, so
    // what withholds the end of it has somewhere to stand.
    $this->actions = $placed ?? $this->assembler->actions($panel->currentButtons());
    $this->help = (new Markup('screen-help', ''))->border();
    $this->overlay = $this->helpScreen();

    $this->equip();

    $this->router = (new KeyRouter($panel))->bind($this->keys);

    // The cursor reaches the buttons where they are drawn, which is beside the
    // panel rather than among its rows - so the router is told about them.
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
   *   from 1, and the room the panel you are in is drawn into. It changes the
   *   blocks it holds, and the screen redraws after it.
   * @param int $interval
   *   The milliseconds to wait for a key before ticking, at least 1.
   *
   * @return $this
   *   The controller.
   *
   * @throws \InvalidArgumentException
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
   * @throws \InvalidArgumentException
   *   When the interval is below 1 millisecond.
   */
  public static function validInterval(int $interval): int {
    if ($interval < 1) {
      throw new \InvalidArgumentException('The tick interval must be at least 1 millisecond.');
    }

    return $interval;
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
    $this->terminal = $terminal;
    $this->detached = FALSE;
    $terminal->setup($this->wash());

    $tick = $this->tick;

    try {
      $this->welcome($terminal, $parser);

      // The outermost panel is opened by the session starting rather than by a
      // key, so what it owes is fetched before the first frame is read.
      $this->fetch();

      $this->ticks = 0;
      $shown = NULL;
      $this->due = $this->due();

      while (!$this->done && !$this->interrupted) {
        if ($this->detached) {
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

          if (!$wake->input) {
            $this->advance($terminal, $wake->streams);

            continue;
          }
        }

        $shown = NULL;
        $bytes = $terminal->read();

        // An empty read means the input is exhausted - the scripted keys ran
        // out, or the stream closed. Stop rather than spin on the same frame.
        if ($bytes === '') {
          break;
        }

        $this->consume($terminal, $parser, $bytes);
      }
    }
    finally {
      // A detached session already restored the terminal, and clearing now
      // would wipe the shell's screen.
      if (!$this->detached) {
        $terminal->unwatchResize();
        $terminal->restore();

        // An abort always leaves a clean screen, even where a consumer opted
        // out of the clear for a session that ends normally.
        if ($this->clearOnExit || $this->interrupted) {
          $terminal->clear();
        }
      }
    }

    if ($this->interrupted) {
      throw new InterruptException('The interactive session was interrupted.');
    }

    if ($this->cancelled) {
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
   * The room the panel you are in is drawn into.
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
    // A terminal that cannot hold the frame is showing a notice instead of the
    // form, so every key but the one that leaves is dropped rather than
    // changing something nobody can see.
    $guarded = $this->guard($terminal) !== '';

    foreach ($parser->parse($bytes) as $key) {
      // The interrupt aborts from anywhere, including from inside an open
      // field, so it is answered above the routing and drops straight out to
      // the teardown with the answers as they stand.
      if ($key->is(KeyName::Interrupt)) {
        $this->interrupted = TRUE;

        return;
      }

      // The session can end on an earlier key in this read, or in a stream
      // callback that ran before the read, so the keys left are dropped.
      if ($this->done) {
        break;
      }

      // Keys typed behind the suspend key were typed at a screen about to
      // leave, so they are dropped.
      if ($key->is(KeyName::Suspend)) {
        $this->suspend($terminal);

        break;
      }

      if ($guarded && !$this->quits($key)) {
        continue;
      }

      $this->handle($key);
    }

    // A detached session keeps its pending query for the first read after it
    // re-attaches, since querying draws the frame.
    if ($this->detached) {
      return;
    }

    // Asked once the whole read is spent rather than once per key, so a burst
    // of typing - or a paste - costs the source one call.
    $this->query();
  }

  /**
   * Lay the frame out again for a terminal that changed size.
   *
   * @param \DrevOps\PhpTui\Terminal\Terminal $terminal
   *   The terminal, already reporting its new size.
   */
  protected function resize(Terminal $terminal): void {
    if (!$this->relayout instanceof \Closure) {
      return;
    }

    $this->theme = ($this->relayout)($terminal->columns());
    $this->renderer = new ScreenRenderer($this->theme, $this->border);
    // The rows were measured against the old width.
    $this->minimumWidth = NULL;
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
    $terminal->restore();
    $this->detached = TRUE;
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
    $this->detached = FALSE;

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
    // Any key dismisses help, so it is spent there before anything else reads
    // it: a reader who asked for help never has to find the way out.
    if ($this->router->isShowingHelp()) {
      $this->router->handle($key);

      return;
    }

    if ($this->quits($key)) {
      $this->leave();

      return;
    }

    // The wheel moves what is in sight rather than where the cursor is, so it
    // is spent here and the row under the cursor stays the row it was on.
    if ($this->wheeled($key)) {
      return;
    }

    // Any other key can move the cursor or a tracked line, so the rule that
    // keeps them in sight is back in force.
    $this->following = TRUE;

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

    // Read before the key reaches it: a row that was open before it and is
    // settled after it is a row whose answer has just been taken.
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
   * A field a condition hides keeps the value it settled on - so it surfaces
   * intact if the condition is satisfied again - but contributes no answer,
   * which is what a collection with no screen at all also hands back.
   *
   * @return \DrevOps\PhpTui\Answers\Answers
   *   The answers, each describing the question it answers.
   */
  public function answers(): Answers {
    $values = [];
    $provenance = [];

    foreach (Tree::fields($this->panel) as $field) {
      if (!($this->active[$field->id()] ?? TRUE)) {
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
    return $this->cancelled;
  }

  /**
   * Whether the session ended on the interrupt key.
   *
   * @return bool
   *   TRUE when it did.
   */
  public function isInterrupted(): bool {
    return $this->interrupted;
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

    return implode("\n", $this->pieces()->renderBanner($this->banner, $this->version)) . "\n\n" . Translator::t('Press any key to continue...');
  }

  /**
   * What is drawn instead of the frame when the terminal cannot hold it.
   *
   * Only a frame that takes the whole terminal can be too small for it: one
   * that takes what it needs is read by scrolling, however little room there
   * is. The notice is centred rather than anchored where the frame would be,
   * because the anchor places content on a screen the frame fits, which this
   * one is not.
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

    // Any key gets past it, but the interrupt aborts here as it does anywhere
    // else rather than dropping a reader into a form they never asked for.
    foreach ($parser->parse($terminal->read()) as $key) {
      if ($key->is(KeyName::Interrupt)) {
        $this->interrupted = TRUE;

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

    // One key at a time needs no terminal, so until a session is running there
    // is nowhere to draw and nothing is drawn.
    if (!$terminal instanceof Terminal) {
      return NULL;
    }

    $notice = $this->guard($terminal);
    $frame = $notice === '' ? $this->chrome($this->frame($terminal), $terminal) : $notice;

    // Redrawing an unchanged frame on every tick would make an idle screen
    // flicker.
    if ($frame !== $shown) {
      $terminal->render($frame);
    }

    return $frame;
  }

  /**
   * The frame as it stands: the furniture rewritten, then drawn outward.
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

    // Both are read out of the router rather than written beside it, so the
    // trail and the keys on offer can never disagree with where the cursor is.
    $this->breadcrumb->trail(...$this->router->trail());
    $this->refresh();

    if ($helping instanceof Field) {
      // Help can run to paragraphs, so it replaces the panel rather than
      // crowding the row that offers it.
      $this->help->title(Translator::t($helping->label()))->body(Translator::t($helping->helpText()));

      return $this->renderer->render($this->overlay, $rows, $columns);
    }

    $this->follow($rows);

    $alone = $this->alone();

    if ($alone instanceof Field) {
      return $this->renderer->render($this->stage($alone), $rows, $columns);
    }

    $staging = $this->staging();

    if ($staging instanceof Screen) {
      return $this->overlaid($staging, $rows, $columns);
    }

    return $this->renderer->render($this->screen, $rows, $columns);
  }

  /**
   * The columns a frame is laid out to.
   *
   * The theme was built for a frame of a stated width and lays every row out
   * to it - a right-aligned badge, a rule, a wrapped description. Drawing that
   * frame to any other width puts the rows and the edge they were aligned
   * against in different places, so the width is read off the theme rather
   * than worked out a second time here; what the theme states is the room
   * inside the frame, and the border it asks for is drawn around that.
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
    // Turning the wheel is a reader looking somewhere other than where they
    // are, so the rule that keeps the cursor in sight stands aside until they
    // move it again - which is the moment it wins back.
    if (!$this->following) {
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
   *   TRUE when the key was spent here, so it travels no further.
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

    $this->following = FALSE;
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

    // A surface is moved against the room it has, and until a session is
    // running there is no terminal to say how much that is.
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
   * The one the wheel points at too: a reader turning it is looking at the
   * surface they are working on, which is the one the cursor is on.
   *
   * @param int $rows
   *   The terminal rows.
   *
   * @return \Generator<int,array{\DrevOps\PhpTui\Screen\Capability\ScrollCapableInterface,int,int,int}>
   *   The surface, the rows its contents come to, the row the cursor is on,
   *   and the rows it was given.
   */
  protected function viewports(int $rows): \Generator {
    $panel = $this->router->current();
    $layout = $panel->currentLayout();
    $focused = $this->router->focused();
    $of = $focused instanceof BlockInterface ? $focused : NULL;
    $room = $this->content($rows);

    // An arrangement whose lines move together is one surface however many
    // regions it is made of, so it is the surface the cursor is followed on.
    if ($layout->isScrolling()) {
      $blocks = array_merge(...array_map(static fn(string $name): array => $layout->in($name)->blocks(), $layout->names()));
      [$total, $row] = $this->located(fn(?BlockInterface $block): array => $this->renderer->reach($layout, $block), $of, $blocks);

      if ($row >= 0) {
        yield [$layout, $total, $row, $room];
      }

      return;
    }

    $sizes = $this->renderer->sizes($layout, $room);

    foreach ($layout->names() as $name) {
      $region = $panel->in($name);

      if (!$region->isScrolling()) {
        continue;
      }

      [$total, $row] = $this->located(fn(?BlockInterface $block): array => $this->renderer->extent($layout, $name, $block), $of, $region->blocks());

      // A region holding neither the focused row nor a tracked line stays
      // where it was left.
      if ($row < 0) {
        continue;
      }

      yield [$region, $total, $row, $this->renderer->inside($region, $sizes[$name] ?? 0)];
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
   * The rows the panel you are in is drawn into.
   *
   * Every panel entered on the way in is given the whole of the region it sits
   * in, so how deep the cursor has gone changes nothing about the arithmetic -
   * beyond the outermost one, which shares the region with the buttons that
   * end the form.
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
    // A frame spends a rule top and bottom, so what the layout is given is the
    // terminal less its chrome.
    $inside = $this->border === Border::None ? $rows : max(0, $rows - self::FRAME_RULES);

    return $this->renderer->sizes($this->screen->currentLayout(), $inside)[$this->body] ?? $inside;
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
   *   TRUE when the key was spent here, so it travels no further.
   */
  protected function pressed(Actions $actions, Key $key): bool {
    $bindings = $this->router->current()->bindings();

    // The buttons sit on one row, so the horizontal keys are what walks them.
    if ($bindings->matches($key, Action::MoveLeft)) {
      $this->step($actions, -1);

      return TRUE;
    }

    if ($bindings->matches($key, Action::MoveRight)) {
      $this->step($actions, 1);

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
   * Asked of the keys that apply right now rather than of the whole map, which
   * is what leaves the key typing itself into an open field: the letter that
   * leaves a panel is a letter while something is collecting one.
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
   * Leaving is not abandoning. The answers stand exactly as they do on a
   * finished form, because somebody who has answered a form and left it has
   * still answered it. A quit confirmation, when one is set, decides whether
   * the session ends.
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
    if ($this->done) {
      return;
    }

    while ($this->standing() instanceof Panel) {
      $this->dismiss(TRUE);
    }

    $this->done = TRUE;
    $this->result = $result;
  }

  /**
   * Move the cursor along the buttons, stopping at the ends.
   *
   * @param \DrevOps\PhpTui\Block\Actions $actions
   *   The buttons.
   * @param int $delta
   *   The buttons to move by.
   */
  protected function step(Actions $actions, int $delta): void {
    $names = $actions->names();
    $at = array_search($actions->selected(), $names, TRUE);
    $next = $names[max(0, min(count($names) - 1, (is_int($at) ? $at : 0) + $delta))] ?? NULL;

    if ($next !== NULL) {
      $actions->select($next);
    }
  }

  /**
   * End the form, close the dialog, or say why neither can happen yet.
   *
   * @param \DrevOps\PhpTui\Block\Actions $actions
   *   The buttons.
   */
  protected function press(Actions $actions): void {
    $ending = Ending::tryFrom((string) $actions->selected());

    // Inside a dialog the pair closes the dialog: what is behind it is still
    // being filled in, so neither button is about the form.
    if ($this->router->current()->isModal()) {
      $this->dismiss($ending === Ending::Cancel);

      return;
    }

    // Abandoning the form is always allowed: only finishing it has to answer
    // for the fields that are owed an answer.
    $owed = $ending === Ending::Cancel ? NULL : $this->owed();

    $actions->refuse($owed);

    if (!$actions->activate()) {
      return;
    }

    $this->done = TRUE;
    $this->cancelled = $ending === Ending::Cancel;
  }

  /**
   * The first field that is owed an answer and has none, and what it says.
   *
   * A field nobody opened never refused anything, so its own guard never ran on
   * it; this is where an answer that was never given is caught instead.
   *
   * @return string|null
   *   The reason, or NULL when every field that is there is answered.
   */
  protected function owed(): ?string {
    foreach (Tree::fields($this->panel) as $field) {
      if (!($this->active[$field->id()] ?? TRUE)) {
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

    // The indicator starts before the work does, so the row says something is
    // happening from the first blocking step rather than after the last.
    $this->paint();

    $workload(new ProgressReporter(function (?string $label) use ($progress): void {
      $progress->advance(1, $label);
      $this->paint();
    }));
  }

  /**
   * Fetch what the panel you are now in owes, before anybody reads it.
   *
   * A set too large or too slow to hold is fetched when the panel holding it is
   * opened rather than when the form starts, so walking into one is what pays
   * for it - and the row says it is still coming while the call blocks.
   */
  protected function fetch(): void {
    if ($this->collector->load($this->router->current(), $this->paint(...))) {
      $this->resettle();
    }
  }

  /**
   * Ask an open row's source for the rows the query it holds names.
   *
   * Unlike a set fetched once, a query source is asked again as what is typed
   * changes - so the call belongs where the typing is read rather than where
   * the panel is opened.
   */
  protected function query(): void {
    $open = $this->editing();
    $editor = $open?->editor();
    $source = $open?->source();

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
      $rows = Option::resolved($source($query, $this->values()));
      $editor->applyQuery($query, $rows);
      $open->settle($this->offered($open, $rows));
    }
    catch (\Throwable) {
      // Consumer code that cannot answer must not end a session over a terminal
      // still in raw mode: the row says so and stays open, and the query is
      // remembered so the same failing call is not made again on every frame.
      $editor->failQuery($query, Translator::t('Could not load options.'));
    }
  }

  /**
   * Everything a row has been offered so far, the latest query included.
   *
   * A query names a slice of a set rather than the set, so what it answers adds
   * to what earlier ones answered: a choice made under one query is still the
   * reader's when the next no longer offers it, and the row it stands for is
   * still there to measure it against.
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

    foreach ([...$field->options(), ...$rows] as $row) {
      if ($row->type === OptionType::Option) {
        $offered[$row->value] = $row->label;
      }
    }

    return $offered;
  }

  /**
   * Hand what an open field holds to an editor of the reader's own.
   *
   * The field asks and the session answers: launching a program means leaving
   * the terminal to it and taking it back afterwards, which is the session's to
   * do and nothing a block could reach.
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

    // What came back is what is being typed, not what was accepted: the field
    // still has to be accepted before it becomes the answer.
    $open->draft($editor->value());
  }

  /**
   * Record how an answer came to be, once somebody has taken it.
   *
   * Taking an answer is what stamps it, whether or not the answer changed: a
   * reader who opened a row and accepted what was there has answered it.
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
    // pressed, so a change of any kind retires it rather than leaving it to
    // contradict what the screen now shows.
    $this->actions->refuse(NULL);

    $this->resettle();
  }

  /**
   * Keep track of the dialogs that opened and closed while a key was handled.
   *
   * A dialog is entered and left through the same keys everything else is, so
   * what tells one from the other is where the cursor ended up. Watching that
   * rather than intercepting the keys is what keeps the router's one rule -
   * inward to whatever binds it - true of a dialog too.
   */
  protected function synchronize(): void {
    $current = $this->router->current();

    // Going into a dialog is where the answers behind it are remembered, so
    // that whatever it does to them can be put back.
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

    foreach (Tree::fields($this->panel) as $field) {
      if (array_key_exists($field->id(), $dialog['values'])) {
        $field->default($dialog['values'][$field->id()]);
      }
    }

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
   * The values a collection with no screen at all would arrive at, put onto the
   * blocks that hold them: one declaration reaches both paths, so a form opens
   * showing exactly what it would have answered headlessly.
   */
  protected function seed(): void {
    [$values, $provenance, $active] = $this->collector->seed($this->panel, $this->supplied, $this->context);

    foreach (Tree::fields($this->panel) as $field) {
      if (array_key_exists($field->id(), $values)) {
        $field->default($values[$field->id()]);
      }
    }

    $this->provenance = $provenance;
    $this->active = $active;

    $this->settled();
  }

  /**
   * Settle the form again over the answers it now holds.
   *
   * The same stages the opening answers went through, so a row that follows the
   * answers narrows, a computed value recomputes, a condition shows or hides a
   * row and a rule that writes a value re-applies - the moment the answer they
   * read is taken rather than at the end of the form.
   */
  protected function resettle(): void {
    [$values, $active] = $this->collector->resettle($this->panel, $this->values(), $this->pinned(), $this->context);

    foreach (Tree::fields($this->panel) as $field) {
      if (array_key_exists($field->id(), $values)) {
        $field->default($values[$field->id()]);
      }
    }

    $this->active = $active;

    $this->settled();
    // In that order: what is there is worked out first, then the cursor is put
    // somewhere that still exists - out of a section that has just gone, and
    // then onto a row of whatever section it lands in.
    $this->router->resurface();
    $this->router->reframe();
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
   * What a condition is measured against: a row that is not there answers
   * nothing, so it cannot decide whether another row is there either.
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
   * A rule computes an answer until somebody answers over it, and detecting one
   * outside the form counts as answering it - so both pin the rule, and every
   * other computed answer follows it.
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
   * Which rows are there at all and how each answer came to be are both facts
   * about the answers rather than about any block, so a block is told them
   * whenever they are worked out again. A section carries what it holds, so a
   * block is told what the answers say about it and about every section above
   * it, rather than about its own rule alone.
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

      // How an answer starts out is not news, so saying it of every untouched
      // row would badge the whole form and tell a reader nothing.
      $field->badge($provenance === Provenance::Default ? '' : $provenance->label());
    }
  }

  /**
   * Advertise the keys that apply right now, unless the form says not to.
   */
  protected function refresh(): void {
    if (!$this->footer) {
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
   * @throws \UnexpectedValueException
   *   When the value is not a list of hints.
   */
  protected static function validHints(mixed $hints): array {
    if (!is_array($hints) || !array_is_list($hints)) {
      throw new \UnexpectedValueException(sprintf('The hint provider must return a list of %s, got %s.', Hint::class, get_debug_type($hints)));
    }

    foreach ($hints as $hint) {
      if (!$hint instanceof Hint) {
        throw new \UnexpectedValueException(sprintf('The hint provider must return a list of %s, got a list holding %s.', Hint::class, get_debug_type($hint)));
      }
    }

    return $hints;
  }

  /**
   * What the keys on offer do, in the order they are advertised by default.
   *
   * Two of them are the session's rather than any block's, which is why they
   * are added here: leaving is about the session, and help is a fact about the
   * question rather than about whatever is collecting the answer.
   *
   * @return list<\DrevOps\PhpTui\Input\Hint>
   *   The fragments.
   */
  protected function defaultHints(): array {
    $open = $this->editing();
    $hints = $this->router->hints();

    // Never beside an open row's keys, where the same letter is something
    // being typed rather than a way out.
    if (!$open instanceof Field) {
      $hints[] = new Hint('quit', Action::Quit);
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
   * draws, so a field with the frame to itself is the same session with one row
   * in front of the reader instead of a list.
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

    $screen->in(self::HEADER)->add($this->breadcrumb);
    $screen->in(self::CONTENT)->add($field);
    $screen->in(self::FOOTER)->add($this->legend);

    return $screen;
  }

  /**
   * Draw the open dialog over the screen it was opened from.
   *
   * @param \DrevOps\PhpTui\Screen\Screen $staging
   *   The screen the dialog is drawn on.
   * @param int $rows
   *   The terminal rows.
   * @param int $columns
   *   The columns the frame is laid out to.
   *
   * @return string
   *   The frame.
   */
  protected function overlaid(Screen $staging, int $rows, int $columns): string {
    $modal = $this->router->current();

    // What is behind the dialog is the screen as it was before it opened, the
    // row the dialog was opened from included.
    $modal->leave();
    $behind = explode("\n", $this->renderer->render($this->screen, $rows, $columns));
    $modal->enter();

    $inset = max(2, intdiv($columns, self::DIALOG_INSET));
    $width = max(1, $columns - 2 * $inset);
    $box = explode("\n", $this->dialog($staging, $rows, $width));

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
   * @param int $rows
   *   The terminal rows.
   * @param int $columns
   *   The columns the dialog is drawn in.
   *
   * @return string
   *   The dialog.
   */
  protected function dialog(Screen $staging, int $rows, int $columns): string {
    // A dialog is as tall as what it holds - it is one thing to read rather
    // than a list to scroll - up to as much of it as the terminal can show.
    $height = min($rows, $this->depth($staging) + self::FRAME_RULES + self::DIALOG_RULES);

    // A dialog with no edge is a dialog nobody can see the edge of, so a form
    // that draws no frame still draws one around what floats over it.
    $renderer = new ScreenRenderer($this->theme, $this->border === Border::None ? Border::Line : $this->border);

    return $renderer->render($staging, $height, $columns);
  }

  /**
   * The rows what a dialog holds comes to, its way out included.
   *
   * @param \DrevOps\PhpTui\Screen\Screen $staging
   *   The screen the dialog is drawn on.
   *
   * @return int
   *   The rows.
   */
  protected function depth(Screen $staging): int {
    [$rows] = $this->renderer->extent($staging->currentLayout(), self::CONTENT);

    return $rows;
  }

  /**
   * The screen a panel drawn over the form is drawn on.
   *
   * A dialog is one thing to read under its title, whatever arrangement the
   * session behind it uses - and its way out is the session's rather than the
   * panel's, so the buttons stand beside the panel here instead of being
   * written into what the form declared.
   *
   * @param \DrevOps\PhpTui\Block\Panel $modal
   *   The panel the dialog is.
   *
   * @return \DrevOps\PhpTui\Screen\Screen
   *   The screen.
   */
  protected function dress(Panel $modal): Screen {
    $screen = (new Screen())->layout(new DefaultLayout());
    $screen->in(self::HEADER)->add(new Breadcrumb($modal->title()));

    $region = $screen->in(self::CONTENT);

    // A dialog that only says something says it here: its standing text is its
    // whole content, where a panel you walk into has rows instead.
    if ($modal->descriptionText() !== '') {
      $region->add(new Markup($modal->id() . '-description', $modal->descriptionText()));
    }

    $actions = $this->assembler->actions($modal->currentButtons());
    $region->add($modal)->add($actions);
    $this->router->furnish($modal, $actions);

    return $screen;
  }

  /**
   * Push back a run of what shows from behind whatever is drawn over it.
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
   * @throws \InvalidArgumentException
   *   When the theme does not implement the elements.
   */
  protected function pieces(): PrimitiveElementsInterface {
    if (!$this->theme instanceof PrimitiveElementsInterface) {
      $elements = PrimitiveElementsInterface::class;

      throw new \InvalidArgumentException(sprintf('%s cannot draw the session chrome: it does not implement %s.', $this->theme::class, $elements));
    }

    return $this->theme;
  }

  /**
   * The narrowest terminal the frame can be read in.
   *
   * Measured once, from the rows the form opens on: a minimum that followed the
   * answers would trip and clear again as they grew, which is a screen nobody
   * can work in rather than a guard.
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

    // A cap is a consumer's word that a narrower frame reads well enough, and
    // a guard asking for more than the cap allows could never be satisfied.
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
   * Tell every row what this session can offer it.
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
   * draws, so asking for help changes what is being read and nothing else.
   *
   * @return \DrevOps\PhpTui\Screen\Screen
   *   The screen.
   */
  protected function helpScreen(): Screen {
    // Help always reads as trail, card, keys - whatever arrangement the
    // session behind it uses.
    $screen = (new Screen())->layout(new DefaultLayout());

    $screen->in(self::HEADER)->add($this->breadcrumb);
    $screen->in(self::CONTENT)->add($this->help);
    $screen->in(self::FOOTER)->add($this->legend);

    return $screen;
  }

  /**
   * Put the consumer's own blocks and flows into the screen's regions.
   *
   * After the assembler rather than instead of it: the furniture a session
   * needs is placed first, so a block of the consumer's lands after the trail
   * or the hints its region already holds rather than in front of them.
   *
   * @param list<array{region:string,block:\DrevOps\PhpTui\Block\BlockInterface,tail:bool}> $placements
   *   The blocks, each named against the region it goes in.
   * @param array<string,\DrevOps\PhpTui\Screen\Axis> $flows
   *   The direction a region runs its blocks, keyed by region name.
   */
  protected function furnish(array $placements, array $flows): void {
    foreach ($flows as $name => $axis) {
      $this->screen->in($name)->flow($axis);
    }

    foreach ($placements as $placement) {
      $region = $this->screen->in($placement['region']);
      $placement['tail'] ? $region->tail($placement['block']) : $region->add($placement['block']);
    }
  }

  /**
   * A piece of standard furniture the assembler put in a region.
   *
   * @param string|null $name
   *   The region the layout keeps for it, or NULL when it keeps none.
   * @param class-string<T> $kind
   *   The kind of block it is.
   *
   * @return T|null
   *   The block, or NULL when the screen carries no such piece.
   *
   * @template T of \DrevOps\PhpTui\Block\BlockInterface
   */
  protected function furniture(?string $name, string $kind): ?object {
    if ($name === NULL) {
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

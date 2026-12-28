<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen;

use DrevOps\PhpTui\Block\Capability\BindCapableInterface;
use DrevOps\PhpTui\Block\Capability\DependCapableInterface;
use DrevOps\PhpTui\Block\Capability\FocusCapableInterface;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\Legend;
use DrevOps\PhpTui\Block\Mode;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Block\Tree;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyMap;
use DrevOps\PhpTui\Input\ScopedKeyMap;

/**
 * Sends a key to the innermost thing that binds it.
 *
 * A key goes to the focused block when that block binds it, and otherwise to
 * the panel holding the block.
 *
 * An open text field binds every printable key as typed input, so the help key
 * reaches it and becomes a character. A closed field binds none, so the same
 * key reaches the panel and opens help.
 *
 * A nested panel that is not entered is a row, so it does not bind the keys
 * that move the cursor past it.
 *
 * @package DrevOps\PhpTui\Screen
 */
final class KeyRouter {

  /**
   * Which of the focusable blocks has the cursor.
   */
  protected int $cursor = 0;

  /**
   * The field whose help is showing, if any is.
   */
  protected ?Field $help = NULL;

  /**
   * The outermost panel of the form, whichever panel is entered.
   */
  protected Panel $root;

  /**
   * The panels left behind on the way in, with the row each was left on.
   *
   * @var list<array{panel:\DrevOps\PhpTui\Block\Panel,cursor:int}>
   */
  protected array $trail = [];

  /**
   * The blocks a session draws beside a panel, keyed by the panel.
   *
   * @var array<int,list<\DrevOps\PhpTui\Block\Capability\FocusCapableInterface>>
   */
  protected array $furniture = [];

  /**
   * Construct a key router.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel it moves around, which is the entered panel.
   */
  public function __construct(protected Panel $panel) {
    $this->root = $panel;

    // A declaration outlives the session driving it, so every panel is left
    // and every field closed before the session starts.
    foreach (Tree::panels($this->panel) as $panel) {
      $panel->leave();
    }

    foreach (Tree::fields($this->panel) as $field) {
      $field->close();
    }

    $this->panel->enter();
    $this->settle();
  }

  /**
   * Make every block in the panel answer to one set of bindings.
   *
   * @param \DrevOps\PhpTui\Input\KeyMap $keys
   *   The resolved bindings for the whole form.
   *
   * @return $this
   *   The router.
   */
  public function bind(KeyMap $keys): static {
    $this->rebind($keys, $this->panel);

    return $this;
  }

  /**
   * Declare the blocks a session draws beside a panel.
   *
   * A session draws the buttons that end a form around it, so they are not
   * among the rows the form declares. A walk of the panel alone does not
   * reach them.
   *
   * The cursor reaches them last, after everything the panel holds, because
   * they are drawn there.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel they stand beside.
   * @param \DrevOps\PhpTui\Block\Capability\FocusCapableInterface ...$blocks
   *   The blocks.
   *
   * @return $this
   *   The router.
   */
  public function furnish(Panel $panel, FocusCapableInterface ...$blocks): static {
    $this->furniture[spl_object_id($panel)] = array_values($blocks);
    $this->settle();

    return $this;
  }

  /**
   * The entered panel.
   *
   * @return \DrevOps\PhpTui\Block\Panel
   *   The panel, which is the one entered last.
   */
  public function current(): Panel {
    return $this->panel;
  }

  /**
   * The titles of the panels entered to get here, outermost first.
   *
   * @return list<string>
   *   The trail.
   */
  public function trail(): array {
    $titles = array_map(static fn(array $step): string => $step['panel']->titleText(), $this->trail);
    $titles[] = $this->panel->titleText();

    return $titles;
  }

  /**
   * The block the cursor is on.
   *
   * @return \DrevOps\PhpTui\Block\Capability\FocusCapableInterface|null
   *   The block, or NULL when nothing in the panel takes focus.
   */
  public function focused(): ?FocusCapableInterface {
    return $this->focusable()[$this->cursor] ?? NULL;
  }

  /**
   * The innermost thing a key reaches right now.
   *
   * @return \DrevOps\PhpTui\Block\Capability\BindCapableInterface
   *   The open block under the cursor, else the panel around it.
   */
  public function binder(): BindCapableInterface {
    $focused = $this->focused();

    return $focused instanceof Field && $focused->mode() === Mode::Edit ? $focused : $this->panel;
  }

  /**
   * The keys that apply right now.
   *
   * @return \DrevOps\PhpTui\Input\ScopedKeyMap
   *   The innermost binder's bindings.
   */
  public function bindings(): ScopedKeyMap {
    return $this->binder()->bindings();
  }

  /**
   * What the keys that apply right now do, as labelled fragments.
   *
   * @return list<\DrevOps\PhpTui\Input\Hint>
   *   The fragments.
   */
  public function hints(): array {
    return $this->binder()->hints();
  }

  /**
   * Rewrite a legend from the keys that apply right now.
   *
   * @param \DrevOps\PhpTui\Block\Legend $legend
   *   The legend.
   *
   * @return \DrevOps\PhpTui\Block\Legend
   *   The same legend, now advertising the innermost binder's keys.
   */
  public function refresh(Legend $legend): Legend {
    return $legend->advertise($this->bindings(), ...$this->hints());
  }

  /**
   * Whether a field's help is showing.
   *
   * @return bool
   *   TRUE when it is.
   */
  public function isShowingHelp(): bool {
    return $this->help instanceof Field;
  }

  /**
   * The field whose help is showing.
   *
   * @return \DrevOps\PhpTui\Block\Field|null
   *   The field, or NULL when none is showing.
   */
  public function helping(): ?Field {
    return $this->help;
  }

  /**
   * Leave the entered panel, as the key bound to leaving does.
   *
   * @return bool
   *   TRUE when there was a panel to return to.
   */
  public function leave(): bool {
    return $this->ascend();
  }

  /**
   * Put the cursor back on a row that exists, after some were removed.
   *
   * The answers decide which rows exist, so the row under the cursor can be
   * removed. A cursor index past the last row points at no block.
   */
  public function reframe(): void {
    $this->cursor = max(0, min($this->cursor, max(0, count($this->focusable()) - 1)));
    $this->settle();
  }

  /**
   * Leave every section the answers have hidden.
   *
   * A hidden section cannot stay entered, because no panel would be drawn. The
   * router leaves panels in reverse order of entry until it reaches a section
   * that is not hidden.
   *
   * It never leaves the outermost panel, which was not entered from another.
   */
  public function resurface(): void {
    while ($this->panel->isHidden() && $this->trail !== []) {
      $this->ascend();
    }
  }

  /**
   * Send a key where it belongs.
   *
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key.
   */
  public function handle(Key $key): void {
    if ($this->help instanceof Field) {
      // Any key dismisses help, so the reader needs no specific key for it.
      $this->help = NULL;

      return;
    }

    $focused = $this->focused();

    if ($focused instanceof Field && $focused->binds($key)) {
      $focused->capture($key);

      return;
    }

    if ($this->panel->binds($key)) {
      $this->inPanel($focused, $key);
    }
  }

  /**
   * Handle a key that reached the panel.
   *
   * @param \DrevOps\PhpTui\Block\Capability\FocusCapableInterface|null $focused
   *   The block with the cursor, if any has it.
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key.
   */
  protected function inPanel(?FocusCapableInterface $focused, Key $key): void {
    $bindings = $this->panel->bindings();

    if ($bindings->matches($key, Action::MoveDown)) {
      $this->moveBy(1);

      return;
    }

    if ($bindings->matches($key, Action::MoveUp)) {
      $this->moveBy(-1);

      return;
    }

    if ($bindings->matches($key, Action::MoveRight)) {
      $this->moveAcross(1);

      return;
    }

    if ($bindings->matches($key, Action::MoveLeft)) {
      $this->moveAcross(-1);

      return;
    }

    if ($bindings->matches($key, Action::Activate)) {
      $this->activate($focused);

      return;
    }

    if ($bindings->matches($key, Action::Back)) {
      $this->ascend();

      return;
    }

    // A field with no help text ignores the help key, so no blank help page
    // opens.
    if ($bindings->matches($key, Action::Help) && $focused instanceof Field && $focused->helpText() !== '') {
      $this->help = $focused;
    }
  }

  /**
   * Do what selecting the block under the cursor does.
   *
   * @param \DrevOps\PhpTui\Block\Capability\FocusCapableInterface|null $focused
   *   The block with the cursor, if any has it.
   */
  protected function activate(?FocusCapableInterface $focused): void {
    if ($focused instanceof Field) {
      $focused->open();

      return;
    }

    if ($focused instanceof Panel) {
      $this->descend($focused);
    }
  }

  /**
   * Enter a nested panel, so the screen draws its contents.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to enter.
   */
  protected function descend(Panel $panel): void {
    $panel->prepare();

    $this->trail[] = ['panel' => $this->panel, 'cursor' => $this->cursor];
    $this->panel = $panel->enter();
    $this->cursor = 0;
    $this->settle();
  }

  /**
   * Leave a panel, restoring the screen and the row it was left on.
   *
   * @return bool
   *   TRUE when there was a panel to return to.
   */
  protected function ascend(): bool {
    // The outermost panel was not entered from another, so there is no panel
    // to return to and the key does nothing.
    if ($this->trail === []) {
      return FALSE;
    }

    $step = array_pop($this->trail);

    $this->panel->leave();
    $this->panel = $step['panel'];
    $this->cursor = $step['cursor'];
    $this->settle();

    return TRUE;
  }

  /**
   * Move the cursor, stopping at the ends rather than wrapping.
   *
   * @param int $delta
   *   The rows to move by.
   */
  protected function moveBy(int $delta): void {
    $count = count($this->focusable());

    if ($count === 0) {
      return;
    }

    $this->cursor = $this->stepped($delta) ?? max(0, min($this->cursor + $delta, $count - 1));
    $this->settle();
  }

  /**
   * Move the cursor across to the region or window beside it.
   *
   * A layout running across steps between its regions. Otherwise windows are
   * drawn side by side, so a move across steps along the visual row of
   * windows and stops at its ends. Anywhere else the cursor has nothing beside
   * it to move to.
   *
   * @param int $delta
   *   The windows to move by.
   */
  protected function moveAcross(int $delta): void {
    $columns = $this->columnEntries();

    // An arrangement running across draws its regions side by side, so the
    // cursor steps to the first row the next region holds. Up and down move
    // through the rows within a region.
    if ($columns !== []) {
      $this->stepAcross($columns, $delta);

      return;
    }

    $at = $this->windowAt();

    if ($at === NULL) {
      return;
    }

    [$row, $column] = $at;
    $windows = $this->windowRows();
    $next = $column + $delta;

    if ($next < 0 || $next >= count($windows[$row])) {
      return;
    }

    $this->cursor = $windows[$row][$next];
    $this->settle();
  }

  /**
   * The row each region of an arrangement running across is entered at.
   *
   * @return list<int>
   *   The first focusable row of each region, in the order they are drawn;
   *   empty when the panel is arranged down rather than across, or when fewer
   *   than 2 of its regions hold a row the cursor can land on.
   */
  protected function columnEntries(): array {
    $layout = $this->panel->regionLayout();

    if ($layout->axis() !== Axis::Columns) {
      return [];
    }

    $entries = [];
    $index = 0;

    foreach ($this->held() as $blocks) {
      if ($blocks !== []) {
        $entries[] = $index;
      }

      $index += count($blocks);
    }

    return count($entries) > 1 ? $entries : [];
  }

  /**
   * Step the cursor to the region beside the one it is in.
   *
   * @param list<int> $entries
   *   The row each region is entered at.
   * @param int $delta
   *   The regions to move by.
   */
  protected function stepAcross(array $entries, int $delta): void {
    $in = 0;

    // The cursor is in the last region whose entry row it has reached, so the
    // step works from any row of a region, not only the first.
    foreach ($entries as $at => $entry) {
      if ($this->cursor >= $entry) {
        $in = $at;
      }
    }

    $next = $in + $delta;

    if ($next < 0 || $next >= count($entries)) {
      return;
    }

    $this->cursor = $entries[$next];
    $this->settle();
  }

  /**
   * Where the cursor lands when it steps off a row of windows, if it is on one.
   *
   * @param int $delta
   *   The visual rows to move by.
   *
   * @return int|null
   *   The block to land on, or NULL when the cursor is not on a window and the
   *   move is the ordinary one from a row to the row after it.
   */
  protected function stepped(int $delta): ?int {
    $at = $this->windowAt();

    if ($at === NULL) {
      return NULL;
    }

    [$row, $column] = $at;
    $windows = $this->windowRows();
    $next = $row + $delta;

    // A move off the top or bottom leaves the grid in 1 step and lands on the
    // row beside the grid, whichever window the cursor was on. With nothing
    // beyond the grid the cursor stays, because the ordinary next-row step
    // would move sideways through the windows.
    if (!isset($windows[$next])) {
      return $this->beside($windows, $delta) ?? $this->cursor;
    }

    // A shorter row cannot be entered past its end, so the cursor lands on the
    // window nearest the column it came from.
    return $windows[$next][min($column, count($windows[$next]) - 1)];
  }

  /**
   * The block on the far side of the grid, in the direction of a move.
   *
   * @param list<list<int>> $windows
   *   The blocks of each visual row of windows.
   * @param int $delta
   *   The direction: below the grid when positive, above it when negative.
   *
   * @return int|null
   *   The block to land on, or NULL when there is nothing beyond the grid.
   */
  protected function beside(array $windows, int $delta): ?int {
    $placed = $windows === [] ? [] : array_merge(...$windows);

    if ($placed === []) {
      return NULL;
    }

    $count = count($this->focusable());

    // The target is the next focusable block past every window, of any kind:
    // a row the panel declared either side of its windows, then a block a
    // session drew beside the panel.
    for ($index = ($delta > 0 ? max($placed) : min($placed)) + $delta; $index >= 0 && $index < $count; $index += $delta) {
      if (!in_array($index, $placed, TRUE)) {
        return $index;
      }
    }

    return NULL;
  }

  /**
   * Which window of the grid the cursor is on, if it is on one.
   *
   * @return array{int,int}|null
   *   The visual row and the place in it, or NULL when the cursor is not on a
   *   window.
   */
  protected function windowAt(): ?array {
    foreach ($this->windowRows() as $row => $blocks) {
      $column = array_search($this->cursor, $blocks, TRUE);

      if (is_int($column)) {
        return [$row, $column];
      }
    }

    return NULL;
  }

  /**
   * The blocks of each visual row of windows, in the order they are drawn.
   *
   * @return list<list<int>>
   *   One entry per visual row, naming the focusable blocks the windows of that
   *   row are; empty when the panel is arranged by no grid.
   */
  protected function windowRows(): array {
    // The layout, not the panel, records where the panel's blocks are drawn.
    // A window is a region of that layout, so the layout's lines give the
    // windows drawn side by side.
    $layout = $this->panel->regionLayout();
    $numbered = [];
    $index = 0;

    foreach ($this->held() as $name => $blocks) {
      $numbered[$name] = [];

      foreach ($blocks as $block) {
        $numbered[$name][] = $index;
        $index++;
      }
    }

    $rows = [];

    foreach ($layout->lines() as $line) {
      $row = [];

      foreach ($line as $name) {
        // Only a previewing region is a window. A region drawing rows is
        // stepped through row by row like any other.
        if (!$layout->named($name)->isPreviewing()) {
          continue;
        }

        foreach ($numbered[$name] ?? [] as $place) {
          $row[] = $place;
        }
      }

      if ($row !== []) {
        $rows[] = $row;
      }
    }

    return $rows;
  }

  /**
   * Focus the block at the cursor index and blur the rest.
   *
   * The rest is the whole form, not only the entered panel. A panel that was
   * left is still drawn, as its row or as a preview window, so a block left
   * focused inside it would draw a second cursor.
   */
  protected function settle(): void {
    $on = $this->focused();

    foreach ($this->everywhere() as $block) {
      if ($block === $on) {
        $block->focus();

        continue;
      }

      $block->blur();
    }
  }

  /**
   * Every block on the form the cursor can be on, in any panel.
   *
   * @return list<\DrevOps\PhpTui\Block\Capability\FocusCapableInterface>
   *   The blocks: everything every panel of the form holds, and everything a
   *   session draws beside one of them.
   */
  protected function everywhere(): array {
    $blocks = [];

    foreach (Tree::panels($this->root) as $panel) {
      foreach ($panel->blocks() as $block) {
        if ($block instanceof FocusCapableInterface) {
          $blocks[] = $block;
        }
      }
    }

    // The furniture is drawn beside the form and not declared in it, so the
    // tree walk does not include it.
    foreach ($this->furniture as $beside) {
      foreach ($beside as $block) {
        $blocks[] = $block;
      }
    }

    return $blocks;
  }

  /**
   * Make a panel and everything in it answer to one set of bindings.
   *
   * @param \DrevOps\PhpTui\Input\KeyMap $keys
   *   The resolved bindings.
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to spread them through.
   */
  protected function rebind(KeyMap $keys, Panel $panel): void {
    $panel->bind($keys);

    foreach ($panel->regionLayout()->names() as $name) {
      foreach ($panel->regionLayout()->named($name)->blocks() as $block) {
        if ($block instanceof Panel) {
          $this->rebind($keys, $block);

          continue;
        }

        if ($block instanceof BindCapableInterface) {
          $block->bind($keys);
        }
      }
    }
  }

  /**
   * The blocks the cursor can land on, in the order they are drawn.
   *
   * @return list<\DrevOps\PhpTui\Block\Capability\FocusCapableInterface>
   *   The blocks: everything the entered panel holds, then whatever the
   *   session draws beside it.
   */
  protected function focusable(): array {
    $blocks = [];

    foreach ($this->held() as $held) {
      foreach ($held as $block) {
        $blocks[] = $block;
      }
    }

    return [...$blocks, ...($this->furniture[spl_object_id($this->panel)] ?? [])];
  }

  /**
   * The blocks the cursor can land on, region by region.
   *
   * @return array<string,list<\DrevOps\PhpTui\Block\Capability\FocusCapableInterface>>
   *   The blocks, keyed by the region they are drawn in, in declaration order.
   */
  protected function held(): array {
    $layout = $this->panel->regionLayout();
    $held = [];

    foreach ($layout->names() as $name) {
      $held[$name] = $this->landable($layout->named($name));
    }

    return $held;
  }

  /**
   * The blocks of a region the cursor can land on, in the order they are drawn.
   *
   * @param \DrevOps\PhpTui\Screen\Region $region
   *   The region.
   *
   * @return list<\DrevOps\PhpTui\Block\Capability\FocusCapableInterface>
   *   The blocks.
   */
  protected function landable(Region $region): array {
    $inline = $region->inlinePanel();
    $landable = [];

    foreach ($region->blocks() as $block) {
      // A row hidden by the answers is not drawn, so the cursor cannot land
      // on it.
      if ($block instanceof DependCapableInterface && $block->isHidden()) {
        continue;
      }

      // The inline panel the region draws in place has no row of its own, so
      // the cursor lands on the rows its regions draw instead.
      if ($block === $inline) {
        foreach ($inline->regionLayout()->names() as $name) {
          array_push($landable, ...$this->landable($inline->regionLayout()->named($name)));
        }

        continue;
      }

      // A block that does not take focus is skipped, so markup can sit
      // between 2 fields.
      if ($block instanceof FocusCapableInterface) {
        $landable[] = $block;
      }
    }

    return $landable;
  }

}

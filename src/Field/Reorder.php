<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Field;

use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\Option;
use DrevOps\PhpTui\Field\Capability\OptionsCapableInterface;
use DrevOps\PhpTui\Field\Capability\PagingCapableInterface;
use DrevOps\PhpTui\Field\Capability\PagingCapableTrait;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Input\Scope;
use DrevOps\PhpTui\Theme\ThemeInterface;

/**
 * A ranking list: pick up the highlighted item and move it to reorder.
 *
 * Up and Down move the highlight. Space picks the highlighted item up, and
 * Up and Down then move it through the list until Space (or Enter) drops it.
 *
 * The field returns every item in its final order - a permutation of the
 * options, never a subset.
 *
 * @package DrevOps\PhpTui\Field
 */
class Reorder extends AbstractField implements OptionsCapableInterface, PagingCapableInterface {

  use PagingCapableTrait;

  /**
   * The items in their current arrangement.
   *
   * @var list<\DrevOps\PhpTui\Block\Option>
   */
  protected array $items;

  /**
   * The highlighted position in the arrangement.
   */
  protected int $cursor = 0;

  /**
   * Whether the highlighted item is held and moves with the cursor.
   */
  protected bool $isGrabbed = FALSE;

  /**
   * Construct a reorder field.
   *
   * @param array<int|string,\DrevOps\PhpTui\Block\Option|string> $options
   *   The items to rank, in display order - a list of options or the
   *   value => label shorthand map.
   * @param list<string> $default
   *   The initial order; values it omits are appended in declared order and
   *   unknown values are ignored, so the arrangement is always a full ranking.
   * @param int|null $page_size
   *   The number of rows shown at once before the list pages; NULL uses the
   *   default.
   */
  public function __construct(array $options, array $default = [], ?int $page_size = NULL) {
    $this->pageSize = $this->resolvePageSize($page_size);

    $by_value = [];
    foreach (Option::list($options) as $row) {
      $by_value[$row->value] = $row;
    }

    $order = Field::canonicalOrder(array_keys($by_value), $default);
    $this->items = array_map(static fn(string $value): Option => $by_value[$value], $order);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function keyScope(): Scope {
    return Scope::field(FieldType::Reorder);
  }

  /**
   * {@inheritdoc}
   */
  public function handle(Key $key): void {
    $keys = $this->bindings();

    if ($this->handleCancel($key)) {
      return;
    }

    if ($keys->matches($key, Action::Accept)) {
      // Accept drops a held item, as the grab action does, so nothing is
      // committed mid-move.
      if ($this->isGrabbed) {
        $this->isGrabbed = FALSE;
      }
      else {
        $this->accept($this->liveValue());
      }

      return;
    }

    if ($keys->matches($key, Action::Grab)) {
      $this->isGrabbed = !$this->isGrabbed;

      return;
    }

    if ($keys->matches($key, Action::MoveUp)) {
      $this->moveCursor(-1);

      return;
    }

    if ($keys->matches($key, Action::MoveDown)) {
      $this->moveCursor(1);
    }
  }

  /**
   * Move the cursor, carrying the held item when one is grabbed.
   *
   * The cursor stops at the first and last item.
   *
   * @param int $delta
   *   The direction: -1 up, +1 down.
   */
  protected function moveCursor(int $delta): void {
    $target = max(0, min(count($this->items) - 1, $this->cursor + $delta));

    if ($target === $this->cursor) {
      return;
    }

    if ($this->isGrabbed) {
      $items = $this->items;
      [$items[$this->cursor], $items[$target]] = [$items[$target], $items[$this->cursor]];
      $this->items = array_values($items);
    }

    $this->cursor = $target;
  }

  /**
   * {@inheritdoc}
   */
  protected function liveValue(): mixed {
    return array_map(static fn(Option $option): string => $option->value, $this->items);
  }

  /**
   * The rows currently shown: the full arrangement, in its current order.
   *
   * @return list<\DrevOps\PhpTui\Block\Option>
   *   The visible rows.
   */
  public function visible(): array {
    return $this->items;
  }

  /**
   * {@inheritdoc}
   */
  protected function renderBody(ThemeInterface $theme): string {
    $visible = $this->visible();
    $viewport = $this->pageViewport(count($visible), $this->cursor);

    $rows = [];

    foreach (array_slice($visible, $viewport->offset, $this->pageSize) as $slot => $option) {
      $rows[] = $this->renderOptionRow($theme, $option, $viewport->offset + $slot === $this->cursor);
    }

    return implode("\n", $this->wrapScrolled($theme, $rows, $viewport));
  }

  /**
   * The description of the highlighted item, empty for a non-selectable row.
   *
   * @return string
   *   The highlighted item's description.
   */
  #[\Override]
  protected function currentDescription(): string {
    if ($this->items === []) {
      return '';
    }

    $current = $this->items[$this->cursor];

    return $current->isSelectable() ? $current->description : '';
  }

  /**
   * Render one row: the marker cell and the (possibly held) item's label.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   * @param \DrevOps\PhpTui\Block\Option $option
   *   The item row.
   * @param bool $current
   *   Whether the row holds the cursor.
   *
   * @return string
   *   The rendered row.
   */
  public function renderOptionRow(ThemeInterface $theme, Option $option, bool $current): string {
    return $this->marker($theme, $current) . ' ' . $this->optionLabel($theme, $option->label, $current);
  }

  /**
   * The 2-column marker cell for a row.
   *
   * A held item shows the up-down glyphs, the plain cursor shows the marker,
   * and every other row is blank - all 2 columns wide so the labels align.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   * @param bool $current
   *   Whether the row holds the cursor.
   *
   * @return string
   *   The 2-column marker cell.
   */
  protected function marker(ThemeInterface $theme, bool $current): string {
    // The glyphs name the 2 directions the item moves in.
    if ($current && $this->isGrabbed) {
      return $theme->keyGlyph(KeyName::Up) . $theme->keyGlyph(KeyName::Down);
    }

    return $this->elements($theme)->fieldOptionSelector($current) . ' ';
  }

  /**
   * {@inheritdoc}
   *
   * While an item is held the labels read "reorder" and "drop", and the
   * accept hint is omitted - a held item cannot be accepted mid-move.
   * Otherwise "move" and "grab" precede the base accept/cancel hints.
   */
  #[\Override]
  public function hints(): array {
    if ($this->isGrabbed) {
      return [
        new Hint('reorder', Action::MoveUp, Action::MoveDown),
        new Hint('drop', Action::Grab),
        new Hint('cancel', Action::Cancel),
      ];
    }

    return [
      new Hint('move', Action::MoveUp, Action::MoveDown),
      new Hint('grab', Action::Grab),
      ...parent::hints(),
    ];
  }

}

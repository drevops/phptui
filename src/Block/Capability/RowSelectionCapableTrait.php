<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block\Capability;

use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Translation\Translator;

/**
 * A single selected row among rows addressed by key.
 *
 * The selection is a key rather than a position, so replacing the rows keeps
 * it on the row with the same key wherever that row now sits.
 *
 * @package DrevOps\PhpTui\Block\Capability
 */
trait RowSelectionCapableTrait {

  /**
   * The key of each row, in the order the rows are drawn.
   *
   * @var list<string>
   */
  protected array $keys = [];

  /**
   * The key of the selected row, or NULL when none is selected.
   */
  protected ?string $selected = NULL;

  /**
   * Select the row with a key, or clear the selection.
   *
   * @param int|string|null $key
   *   The row key, or NULL to select nothing.
   *
   * @return static
   *   The block.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When no row has the key.
   */
  public function select(int|string|null $key): static {
    if ($key === NULL) {
      $this->selected = NULL;

      return $this;
    }

    if (!in_array((string) $key, $this->keys, TRUE)) {
      throw new FormException(Translator::t('@subject has no row with key "@key" to select. Its rows: @keys.', [
        '@subject' => $this->selectionSubject(),
        '@key' => $key,
        '@keys' => implode(', ', $this->keys),
      ]));
    }

    $this->selected = (string) $key;

    return $this;
  }

  /**
   * Move the selection by a number of rows, stopping at the first and last.
   *
   * With nothing selected, the first row is selected whichever way the
   * selection was moved.
   *
   * @param int $delta
   *   The rows to move by: negative towards the first row.
   *
   * @return static
   *   The block.
   */
  public function move(int $delta): static {
    if ($this->keys === []) {
      return $this;
    }

    $position = $this->position();
    $target = $position === NULL ? 0 : max(0, min(count($this->keys) - 1, $position + $delta));
    $this->selected = $this->keys[$target];

    return $this;
  }

  /**
   * The key of the selected row.
   *
   * @return string|null
   *   The key, or NULL when nothing is selected.
   */
  public function selected(): ?string {
    return $this->selected;
  }

  /**
   * Replace the row keys, keeping the selection where the rules say.
   *
   * The selection stays on the row with the same key. When that key is gone,
   * it moves to the row now at the position the selected row held, or to the
   * last row when fewer remain; with no rows left nothing is selected.
   *
   * @param list<int|string> $keys
   *   The new keys, in the order the rows are drawn.
   */
  protected function rekey(array $keys): void {
    $position = $this->position();
    // PHP turns a numeric-string key into an integer, so keys are compared as
    // strings whichever way they arrived.
    $this->keys = array_map(strval(...), $keys);

    if ($this->selected === NULL || in_array($this->selected, $this->keys, TRUE)) {
      return;
    }

    $this->selected = $this->keys === [] ? NULL : $this->keys[min((int) $position, count($this->keys) - 1)];
  }

  /**
   * The block named in a selection error: its kind and its id.
   *
   * @return string
   *   The subject, e.g. 'Table "orders"'.
   */
  protected function selectionSubject(): string {
    return sprintf('%s "%s"', (new \ReflectionClass($this))->getShortName(), $this->id());
  }

  /**
   * Where the selected row sits among the rows.
   *
   * @return int|null
   *   The index, or NULL when nothing is selected.
   */
  protected function position(): ?int {
    $index = $this->selected === NULL ? FALSE : array_search($this->selected, $this->keys, TRUE);

    return $index === FALSE ? NULL : $index;
  }

}

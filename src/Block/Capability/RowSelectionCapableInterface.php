<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block\Capability;

/**
 * A block that holds 1 selected row among rows addressed by key.
 *
 * {@see RowSelectionCapableTrait} carries the default implementation.
 *
 * @package DrevOps\PhpTui\Block\Capability
 */
interface RowSelectionCapableInterface {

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
  public function select(int|string|null $key): static;

  /**
   * Move the selection by a number of rows, stopping at the first and last.
   *
   * @param int $delta
   *   The rows to move by: negative towards the first row.
   *
   * @return static
   *   The block.
   */
  public function move(int $delta): static;

  /**
   * The key of the selected row.
   *
   * @return string|null
   *   The key, or NULL when nothing is selected.
   */
  public function selected(): ?string;

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Field\Capability;

use DrevOps\PhpTui\Block\SelectionBounds;

/**
 * A multi-value field that limits how many values may be selected.
 *
 * {@see SelectionBoundedCapableTrait} carries the default implementation.
 *
 * @package DrevOps\PhpTui\Field\Capability
 */
interface SelectionBoundedCapableInterface {

  /**
   * The declared selection-count bounds.
   *
   * @return \DrevOps\PhpTui\Block\SelectionBounds|null
   *   The bounds, or NULL when the selection count is unbounded.
   */
  public function selectionBounds(): ?SelectionBounds;

}

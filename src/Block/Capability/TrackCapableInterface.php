<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block\Capability;

/**
 * A block with a line of its own to keep in sight when its surface scrolls.
 *
 * Tracking is separate from focus: the block takes no cursor, but the region
 * or arrangement it sits in scrolls to its tracked line as it would to the
 * focused row. Where the focused block shares the surface, the focus wins.
 *
 * @package DrevOps\PhpTui\Block\Capability
 */
interface TrackCapableInterface {

  /**
   * The line of what this block draws to keep in sight.
   *
   * @return int|null
   *   The line, counted from 0, or NULL when there is none to keep.
   */
  public function trackedLine(): ?int;

  /**
   * The leading lines of what this block draws to hold in place as it scrolls.
   *
   * The lines are held only when this block is the first one its region
   * scrolls, so they stay with the region's pinned blocks.
   *
   * @return int
   *   The lines, counted from the first; 0 holds none.
   */
  public function heldLines(): int;

}

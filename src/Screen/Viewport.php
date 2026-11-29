<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen;

/**
 * The computed state of a scrolling viewport.
 *
 * @package DrevOps\PhpTui\Screen
 */
final readonly class Viewport {

  /**
   * Construct a viewport state.
   *
   * @param int $offset
   *   The index of the first visible line.
   * @param bool $isMoreAbove
   *   Whether there is content scrolled off above (▲).
   * @param bool $isMoreBelow
   *   Whether there is content scrolled off below (▼).
   */
  public function __construct(
    public int $offset,
    public bool $isMoreAbove,
    public bool $isMoreBelow,
  ) {
  }

}

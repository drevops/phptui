<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen;

/**
 * The room the panel you are in is drawn into.
 *
 * @package DrevOps\PhpTui\Screen
 */
final readonly class Size {

  /**
   * Construct a size.
   *
   * @param int $columns
   *   The columns every block lays out to.
   * @param int $rows
   *   The rows the panel may fill, whether or not its blocks fill them.
   */
  public function __construct(
    public int $columns,
    public int $rows,
  ) {
  }

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen\Layout;

use DrevOps\PhpTui\Screen\Axis;

/**
 * A layout of 3 regions stacked, with the middle one scrolling.
 *
 * The header and the footer are 1 row each whatever the terminal height,
 * which no share can express, and the content takes whatever is left.
 *
 * @package DrevOps\PhpTui\Screen\Layout
 */
final class DefaultLayout extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Rows);

    $this->region(RegionName::Header)->fixed(1);
    $this->region(RegionName::Content)->scrolls();
    $this->region(RegionName::Footer)->fixed(1);
  }

}

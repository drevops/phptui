<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Screen\Layout;

use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Layout\AbstractLayout;
use DrevOps\PhpTui\Screen\Layout\RegionName;

/**
 * Test fixture: a layout declaring a region under an integer-backed name.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Screen\Layout
 */
final class NumberedLayout extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Rows);

    $this->region(RegionName::Content)->scrolls();
    $this->region(NumberedRegion::Stall)->fixed(1);
  }

}

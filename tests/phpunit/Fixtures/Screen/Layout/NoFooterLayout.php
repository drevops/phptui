<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Screen\Layout;

use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Layout\AbstractLayout;
use DrevOps\PhpTui\Screen\Layout\RegionName;

/**
 * Test fixture: a trail and the form, with nothing pinned under it.
 *
 * The form runs to the foot of the frame, so what it ends on is what the
 * frame's own edge meets - which is the arrangement a test needs to ask what
 * happens where a block's line and the box's line are the same line.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Screen\Layout
 */
final class NoFooterLayout extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Rows);

    $this->region(RegionName::Header)->fixed(1);
    $this->region(RegionName::Content)->scrolls();
  }

}

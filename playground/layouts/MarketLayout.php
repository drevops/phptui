<?php

declare(strict_types=1);

namespace Playground\Layouts;

use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Layout\AbstractLayout;
use DrevOps\PhpTui\Screen\Layout\RegionName;

/**
 * The default arrangement with a taller trail: 2 rows of it instead of 1.
 *
 * A layout names its regions and nothing that is drawn in them, so any form can
 * use it. Whatever assembles the screen decides what goes in "header",
 * "content" and "footer", so a layout with those 3 names gets the trail, the
 * form and the key hints.
 */
final class MarketLayout extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Rows);

    // A fixed size is a count of cells, so the header is 2 rows on every
    // terminal. The second row holds another block, or stays blank.
    $this->region(RegionName::Header)->fixed(2);
    // Declaring neither size is a share of one, so the form takes whatever the
    // 3 fixed rows leave, and scrolls once it has more rows than that.
    $this->region(RegionName::Content)->scrolls();
    $this->region(RegionName::Footer)->fixed(1);
  }

}

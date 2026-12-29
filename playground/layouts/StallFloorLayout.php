<?php

declare(strict_types=1);

namespace Playground\Layouts;

use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Layout\AbstractLayout;
use DrevOps\PhpTui\Theme\BorderSide;

/**
 * The stalls beside a standing noticeboard, in 2 columns of unequal width.
 *
 * A share is of whatever is left over, so 3 and 2 mean the stalls column
 * takes half again what the noticeboard does at every terminal width.
 *
 * The noticeboard declares its own box, which sets it apart from the stalls.
 * The box takes a row top and bottom and a column each side of the cells the
 * layout granted.
 */
final class StallFloorLayout extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Columns);

    $this->region(MarketRegion::Stalls)->flex(3)->scrolls();
    $this->region(MarketRegion::Noticeboard)->flex(2)->border(BorderSide::ALL, NULL, 'Today at the market');
  }

}

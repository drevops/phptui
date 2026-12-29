<?php

declare(strict_types=1);

namespace Playground\Layouts;

use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Layout\AbstractLayout;

/**
 * The produce beside the delivery notes, in 2 columns of unequal width.
 *
 * AbstractLayout does the sizing arithmetic, so a subclass only declares which
 * way its regions run and what they are called. A block goes in by name, so
 * nothing here depends on the order of declaration.
 *
 * A share is of the space that is left over, so 3 and 2 mean the same as 30 and
 * 20: the produce column is 1.5 times as wide as the delivery column at every
 * terminal width.
 */
final class StallLayout extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Columns);

    // Scrolling is declared per region, so a long produce list scrolls while
    // the delivery column stays in place.
    $this->region(MarketRegion::Produce)->flex(3)->scrolls();
    $this->region(MarketRegion::Delivery)->flex(2);
  }

}

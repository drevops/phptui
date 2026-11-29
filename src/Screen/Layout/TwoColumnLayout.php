<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen\Layout;

use DrevOps\PhpTui\Screen\Axis;

/**
 * A layout of 2 regions side by side, sharing the width evenly.
 *
 * @package DrevOps\PhpTui\Screen\Layout
 */
final class TwoColumnLayout extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Columns);

    $this->region(RegionName::Left);
    $this->region(RegionName::Right);
  }

}

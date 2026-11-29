<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen\Layout;

use DrevOps\PhpTui\Screen\Axis;

/**
 * One scrolling region, the usual arrangement of a panel.
 *
 * A single-region layout needs no special axis: it is a rows layout that
 * declares 1 region. A form picks it by the shipped name 'panel'.
 *
 * @package DrevOps\PhpTui\Screen\Layout
 */
final class PanelLayout extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Rows);

    $this->region(self::CONTENT)->scrolls();
  }

}

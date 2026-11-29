<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen\Layout;

use DrevOps\PhpTui\Screen\Axis;

/**
 * Two regions side by side, sharing the width evenly.
 *
 * @package DrevOps\PhpTui\Screen\Layout
 */
final class TwoColumnLayout extends AbstractLayout {

  /**
   * The region on the left.
   */
  protected const string LEFT = 'left';

  /**
   * The region on the right.
   */
  protected const string RIGHT = 'right';

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Columns);

    $this->region(self::LEFT);
    $this->region(self::RIGHT);
  }

}

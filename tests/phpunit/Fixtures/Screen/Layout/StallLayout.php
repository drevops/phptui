<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Screen\Layout;

use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Furniture;
use DrevOps\PhpTui\Screen\Layout\AbstractLayout;

/**
 * Test fixture: a layout that calls its regions something else.
 *
 * It says where each piece of furniture goes rather than leaving the
 * conventional names to answer, so a test can prove the assembler reads the
 * layout instead of guessing at the names it happens to have used.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Screen\Layout
 */
final class StallLayout extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Columns);

    $this->region(OrchardRegion::Aside)->fixed(24);
    $this->region(OrchardRegion::Main)->flex(1)->scrolls();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function furnishes(Furniture $piece): OrchardRegion {
    return $piece === Furniture::Body ? OrchardRegion::Main : OrchardRegion::Aside;
  }

}

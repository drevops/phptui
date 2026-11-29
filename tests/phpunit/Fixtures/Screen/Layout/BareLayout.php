<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Screen\Layout;

use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Furniture;
use DrevOps\PhpTui\Screen\Layout\AbstractLayout;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Screen\Layout\RegionNameInterface;

/**
 * Test fixture: a layout that keeps the trail and the keys off the screen.
 *
 * It declares the conventional regions and still answers NULL for everything
 * but the form, so a test can prove a piece with nowhere to go is left undrawn
 * rather than falling back to a region that happens to exist.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Screen\Layout
 */
final class BareLayout extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Rows);

    $this->region(RegionName::Header)->fixed(1);
    $this->region(RegionName::Content)->scrolls();
    $this->region(RegionName::Footer)->fixed(1);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function furnishes(Furniture $piece): ?RegionNameInterface {
    return $piece === Furniture::Body ? parent::furnishes($piece) : NULL;
  }

}

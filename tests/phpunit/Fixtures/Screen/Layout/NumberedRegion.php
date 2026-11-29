<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Screen\Layout;

use DrevOps\PhpTui\Screen\Layout\RegionNameInterface;

/**
 * Test fixture: a region name backed by an integer.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Screen\Layout
 */
enum NumberedRegion: int implements RegionNameInterface {

  case Stall = 7;

}

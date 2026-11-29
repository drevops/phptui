<?php

declare(strict_types=1);

namespace Playground\Layouts;

use DrevOps\PhpTui\Screen\Layout\LayoutNameInterface;

/**
 * The names the playground registers its own layouts under.
 */
enum MarketLayoutName: string implements LayoutNameInterface {

  case Stall = 'stall';
  case Market = 'market';
  case MarketHall = 'market-hall';
  case StallFloor = 'stall-floor';

}

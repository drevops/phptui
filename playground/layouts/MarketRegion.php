<?php

declare(strict_types=1);

namespace Playground\Layouts;

use DrevOps\PhpTui\Screen\Layout\RegionNameInterface;

/**
 * The regions the playground's own layouts declare.
 */
enum MarketRegion: string implements RegionNameInterface {

  case Masthead = 'masthead';
  case Aisles = 'aisles';
  case Statusbar = 'statusbar';
  case Produce = 'produce';
  case Delivery = 'delivery';
  case Stalls = 'stalls';
  case Noticeboard = 'noticeboard';
  case Log = 'log';

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Screen\Layout;

use DrevOps\PhpTui\Screen\Layout\RegionNameInterface;

/**
 * Test fixture: the regions the test layouts declare of their own.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Screen\Layout
 */
enum OrchardRegion: string implements RegionNameInterface {

  case A = 'a';
  case Aside = 'aside';
  case B = 'b';
  case Board = 'board';
  case Body = 'body';
  case Bottom = 'bottom';
  case C = 'c';
  case Crates = 'crates';
  case Log = 'log';
  case Main = 'main';
  case Middle = 'middle';
  case Note = 'note';
  case Notes = 'notes';
  case Orchard = 'orchard';
  case Rows = 'rows';
  case Sidebar = 'sidebar';
  case Top = 'top';

}

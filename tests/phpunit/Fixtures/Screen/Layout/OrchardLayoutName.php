<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Screen\Layout;

use DrevOps\PhpTui\Screen\Layout\LayoutNameInterface;

/**
 * Test fixture: names a consumer registers its own layouts under.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Screen\Layout
 */
enum OrchardLayoutName: string implements LayoutNameInterface {

  case Sidebar = 'sidebar';
  case Bogus = 'bogus';
  case Abstract = 'abstract';
  case Grid = 'grid';
  case Bare = 'bare';
  case Unregistered = 'unregistered';

}

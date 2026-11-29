<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Theme;

use DrevOps\PhpTui\Theme\ThemeNameInterface;

/**
 * Test fixture: names a consumer registers its own themes under.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Theme
 */
enum OrchardThemeName: string implements ThemeNameInterface {

  case Registered = 'registered';
  case Bogus = 'bogus';
  case Floor = 'floor';
  case Blank = 'blank';
  case Orchard = 'orchard';
  case Unregistered = 'unregistered';

}

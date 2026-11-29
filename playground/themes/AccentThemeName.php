<?php

declare(strict_types=1);

namespace Playground\Themes;

use DrevOps\PhpTui\Theme\ThemeNameInterface;

/**
 * The name the playground registers the AccentTheme under.
 */
enum AccentThemeName: string implements ThemeNameInterface {

  case Accent = 'accent';

}

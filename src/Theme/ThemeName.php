<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

/**
 * The names of the shipped themes.
 *
 * @package DrevOps\PhpTui\Theme
 */
enum ThemeName: string implements ThemeNameInterface {

  case Default = 'default';
  case Midnight = 'midnight';
  case Frost = 'frost';
  case Ember = 'ember';
  case Mono = 'mono';
  case Dos = 'dos';

  // Selects the default theme; the dark or light mode is detected separately.
  case Auto = 'auto';

}

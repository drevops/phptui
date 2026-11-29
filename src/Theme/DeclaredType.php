<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

/**
 * A type a constructor parameter declares, as PHP names it.
 *
 * The cases are the types that accept a frame width or the theme options:
 * `int`, {@see ThemeOptions}, their wider forms `float` and `object`, and
 * `mixed`. A parameter declaring any other type accepts neither.
 *
 * @package DrevOps\PhpTui\Theme
 */
enum DeclaredType: string {

  // A frame width as it is measured.
  case Int = 'int';

  // Strict typing widens an integer argument to a float parameter.
  case Float = 'float';

  // The display options.
  case ThemeOptions = ThemeOptions::class;

  // The display options are an object, so an object parameter accepts them.
  case Object = 'object';

  // A parameter that accepts any value.
  case Mixed = 'mixed';

}

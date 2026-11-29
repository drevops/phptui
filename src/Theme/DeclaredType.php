<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

/**
 * A type a constructor parameter declares, as PHP names it.
 *
 * The cases are the types that accept a frame width or an options array:
 * `int`, `array`, their wider forms `float` and `iterable`, and `mixed`. A
 * parameter declaring any other type accepts neither.
 *
 * @package DrevOps\PhpTui\Theme
 */
enum DeclaredType: string {

  // A frame width as it is measured.
  case Int = 'int';

  // Strict typing widens an integer argument to a float parameter.
  case Float = 'float';

  // The display options, keyed by name.
  case Array = 'array';

  // An array is an iterable, so an iterable parameter accepts an array.
  case Iterable = 'iterable';

  // A parameter that accepts any value.
  case Mixed = 'mixed';

}

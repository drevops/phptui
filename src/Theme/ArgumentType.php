<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

/**
 * An argument passed to a theme's constructor.
 *
 * The factory passes only a frame width and the theme options, so the set is
 * closed at 2 cases. More than 1 declared type satisfies each case, because a
 * parameter with a wider type still accepts the argument.
 *
 * @package DrevOps\PhpTui\Theme
 */
enum ArgumentType {

  // The frame width the theme lays its rows out to.
  case Width;

  // The display options, as a ThemeOptions.
  case Options;

  /**
   * The types a parameter can declare and still take this argument.
   *
   * @return list<\DrevOps\PhpTui\Theme\DeclaredType>
   *   The types.
   */
  public function accepted(): array {
    return match ($this) {
      self::Width => [DeclaredType::Int, DeclaredType::Float, DeclaredType::Mixed],
      self::Options => [DeclaredType::ThemeOptions, DeclaredType::Object, DeclaredType::Mixed],
    };
  }

}

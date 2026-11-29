<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

/**
 * A display option a theme reads.
 *
 * The set is open: the library ships {@see ThemeOption} for the options every
 * shipped theme reads, and a custom theme brings an enum of its own that
 * implements this interface and lists it in the theme's option types.
 *
 * Each case declares the values it accepts, so a theme validates an option
 * against the option itself.
 *
 * @package DrevOps\PhpTui\Theme
 */
interface ThemeOptionInterface extends \BackedEnum {

  /**
   * The values the option accepts.
   *
   * @return list<mixed>|null
   *   The accepted values - enum cases or booleans - or NULL when the option
   *   takes any non-negative integer.
   */
  public function allowed(): ?array;

}

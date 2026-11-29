<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme\Capability;

/**
 * A theme that paints, and reads the background it paints onto.
 *
 * 1 interface, not 2, because a colour is chosen against a background: a
 * colour legible on a dark terminal is not legible on a light one. Declaring
 * this grants an element a palette and the isDark() answer for choosing
 * between 2 colours.
 *
 * A theme that declares nothing returns the strings it was given, so a form
 * renders in a terminal that supports nothing.
 *
 * @package DrevOps\PhpTui\Theme\Capability
 */
interface ColorSchemeCapableInterface {

  /**
   * Whether colour reaches the terminal.
   *
   * @return bool
   *   TRUE when an element may paint.
   */
  public function isColor(): bool;

  /**
   * Whether the terminal's background is dark.
   *
   * @return bool
   *   TRUE when it is.
   */
  public function isDark(): bool;

}

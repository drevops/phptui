<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme\Capability;

/**
 * A theme that can draw glyphs outside ASCII.
 *
 * Declaring this lets an element choose between a glyph and its ASCII
 * stand-in.
 *
 * @package DrevOps\PhpTui\Theme\Capability
 */
interface UnicodeCapableInterface {

  /**
   * Whether the terminal draws glyphs outside ASCII.
   *
   * @return bool
   *   TRUE when an element may draw one.
   */
  public function isUnicode(): bool;

}

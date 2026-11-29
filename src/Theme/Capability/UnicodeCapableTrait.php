<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme\Capability;

/**
 * Glyph behaviour: the single place that picks a glyph or its stand-in.
 *
 * A theme that uses this trait sets the flag and inherits glyph(), so no
 * element checks the display mode itself.
 *
 * @package DrevOps\PhpTui\Theme\Capability
 */
trait UnicodeCapableTrait {

  /**
   * Whether the terminal draws glyphs outside ASCII.
   */
  protected bool $isUnicode = TRUE;

  /**
   * {@inheritdoc}
   */
  public function isUnicode(): bool {
    return $this->isUnicode;
  }

  /**
   * Pick between a glyph and the stand-in drawn where the glyph cannot be.
   *
   * Both forms are passed together, so neither display mode can be set and the
   * other silently left broken.
   *
   * @param string $glyph
   *   The glyph.
   * @param string $ascii
   *   Its ASCII stand-in.
   *
   * @return string
   *   Whichever the terminal draws.
   */
  protected function glyph(string $glyph, string $ascii): string {
    return $this->isUnicode ? $glyph : $ascii;
  }

}

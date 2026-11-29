<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme\Override;

/**
 * A glyph and the ASCII stand-in drawn where the glyph cannot be.
 *
 * Both forms are set together, so a consumer cannot set 1 display mode and
 * silently leave the other broken.
 *
 * @package DrevOps\PhpTui\Theme\Override
 */
final readonly class Glyph {

  /**
   * Construct a glyph pair.
   *
   * @param string $glyph
   *   The glyph.
   * @param string $ascii
   *   Its ASCII stand-in.
   */
  public function __construct(
    public string $glyph,
    public string $ascii,
  ) {
  }

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

use DrevOps\PhpTui\Theme\Override\Glyph;
use DrevOps\PhpTui\Theme\Tone;

/**
 * A mark a board draws: a glyph, its ASCII stand-in and a tone.
 *
 * A consumer implements this on its own enum of marks. The board hands the
 * pair and the tone to the theme, which picks the glyph for the display mode
 * and the colour for the tone.
 *
 * @code
 * enum Crate: string implements MarkInterface {
 *   case Packed = 'packed';
 *   case Bruised = 'bruised';
 *
 *   public function glyph(): Glyph {
 *     return $this === self::Packed ? new Glyph('✓', '+') : new Glyph('✗', 'x');
 *   }
 *
 *   public function tone(): ?Tone {
 *     return $this === self::Packed ? Tone::Success : Tone::Error;
 *   }
 * }
 * @endcode
 *
 * @package DrevOps\PhpTui\Block
 */
interface MarkInterface {

  /**
   * The glyph and its ASCII stand-in.
   *
   * @return \DrevOps\PhpTui\Theme\Override\Glyph
   *   The pair. An empty stand-in draws nothing in ASCII, and the board leaves
   *   no separator behind it.
   */
  public function glyph(): Glyph;

  /**
   * The tone the mark is drawn in.
   *
   * @return \DrevOps\PhpTui\Theme\Tone|null
   *   The tone, or NULL for the theme's plain text colour.
   */
  public function tone(): ?Tone;

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

use DrevOps\PhpTui\Input\KeyName;

/**
 * The part of a theme that belongs to no single block.
 *
 * Every styled element belongs to the block that declares it, so a theme
 * implements 1 `*ElementsInterface` per block. This interface holds what no
 * block owns: the content width and the text a theme writes for a key.
 *
 * DEFAULT_WIDTH is the layout width when no terminal has been measured. It is
 * a constant and not a method, so every theme shares 1 value.
 *
 * Both methods take plain scalars and enum cases, as an element does. Neither
 * takes a value object or form state.
 *
 * A theme declares each capability it supports. Declaring
 * {@see \DrevOps\PhpTui\Theme\Capability\ColorSchemeCapableInterface},
 * {@see \DrevOps\PhpTui\Theme\Capability\UnicodeCapableInterface} or any other
 * capability grants the matching facility.
 *
 * A theme that declares none returns the strings it was given, so a form
 * renders in a terminal that supports nothing.
 *
 * @code
 * final class OrchardTheme extends AbstractTheme implements ColorSchemeCapableInterface {
 *   use ColorSchemeCapableTrait;
 *
 *   public function fieldLabel(string $text): string { return $this->paint(Sgr::of(Sgr::Bold, Sgr::Green), $text); }
 * }
 * @endcode
 *
 * The {@see Mode}, {@see Spacing} and {@see Border} enums carry the display
 * options a consumer passes in the theme options array (as enum cases or their
 * string values).
 *
 * @package DrevOps\PhpTui\Theme
 */
interface ThemeInterface {

  /**
   * The layout width, in columns, when no terminal has been measured.
   *
   * The frame is narrow enough to read a line of prose across. The constant
   * sits on the contract, so the code that builds a theme and the primitives
   * share 1 value without naming a concrete theme class.
   */
  public const int DEFAULT_WIDTH = 76;

  /**
   * The width, in columns, available for the content a theme lays out.
   *
   * The frame's inner width, less any border and gutter. Every block measures
   * against it, and no block learns where its own space ends.
   *
   * A card wraps to it and a badge column ends at it. A field drops a line
   * that does not fit instead of wrapping it into fragments.
   *
   * Reading it from the theme keeps 1 width across the whole frame.
   *
   * @return int
   *   The width.
   */
  public function contentWidth(): int;

  /**
   * The text this theme writes for 1 key.
   *
   * The legend, a field prompt and the quit notice must spell a key the same
   * way. The spelling is vocabulary and not styling, so it belongs to no block.
   *
   * A named key arrives as its name and a typed key as its character. The
   * method takes an enum or a scalar, as an element does, and never the input
   * layer's key value object.
   *
   * @param \DrevOps\PhpTui\Input\KeyName|string $key
   *   The named key, or the character a typed key writes.
   *
   * @return string
   *   The key as this theme writes it.
   */
  public function keyGlyph(KeyName|string $key): string;

}

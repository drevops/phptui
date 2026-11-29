<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme\Override;

use DrevOps\PhpTui\Theme\Sgr;

/**
 * The legend's elements, as a consumer patches them.
 *
 * The group implies the block's prefix, so `separator()` patches the legend's
 * separator only.
 *
 * @package DrevOps\PhpTui\Theme\Override
 */
final class LegendOverrides {

  /**
   * Construct a group over the patch it writes into.
   *
   * @param \DrevOps\PhpTui\Theme\Override\Overrides $overrides
   *   The patch being collected.
   */
  public function __construct(
    protected Overrides $overrides,
  ) {
  }

  /**
   * Draw the mark between 2 entries with this glyph.
   *
   * @param string $glyph
   *   The glyph.
   * @param string $ascii
   *   Its ASCII stand-in.
   *
   * @return $this
   *   The group.
   */
  public function separator(string $glyph, string $ascii): static {
    $this->overrides->setGlyph(ThemeElement::LegendSeparator, $glyph, $ascii);

    return $this;
  }

  /**
   * Paint a key in these colours.
   *
   * @param \DrevOps\PhpTui\Theme\Sgr ...$parts
   *   The palette parts, in order (e.g. Sgr::Bold, Sgr::Cyan).
   *
   * @return $this
   *   The group.
   */
  public function key(Sgr ...$parts): static {
    $this->overrides->setStyle(ThemeElement::LegendKey, Sgr::of(...$parts));

    return $this;
  }

}

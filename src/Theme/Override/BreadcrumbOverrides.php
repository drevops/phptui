<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme\Override;

/**
 * The breadcrumb's elements, as a consumer patches them.
 *
 * The group implies the block's prefix, so `separator()` patches the
 * breadcrumb's separator only.
 *
 * @package DrevOps\PhpTui\Theme\Override
 */
final class BreadcrumbOverrides {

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
   * Draw the mark between 2 segments with this glyph.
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
    $this->overrides->setGlyph(ThemeElement::BreadcrumbSeparator, $glyph, $ascii);

    return $this;
  }

}

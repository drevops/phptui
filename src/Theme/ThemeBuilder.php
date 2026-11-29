<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

use DrevOps\PhpTui\Theme\Override\BreadcrumbOverrides;
use DrevOps\PhpTui\Theme\Override\FieldOverrides;
use DrevOps\PhpTui\Theme\Override\LegendOverrides;
use DrevOps\PhpTui\Theme\Override\Overrides;

/**
 * Patches a theme's elements without subclassing it.
 *
 * A subclass can restyle every element, which is more than a change of glyph
 * needs. The overrides are grouped by the block that declares the elements, so
 * each group implies the prefix: `separator()` under `breadcrumb()` and
 * `separator()` under `legend()` patch different elements.
 *
 * @code
 * $overrides = (new ThemeBuilder())
 *   ->breadcrumb(fn(BreadcrumbOverrides $b) => $b
 *     ->separator('›', '>'))
 *   ->legend(fn(LegendOverrides $l) => $l
 *     ->separator('·', '|')
 *     ->key(Sgr::Bold))
 *   ->field(fn(FieldOverrides $f) => $f
 *     ->selector('❯', '>')
 *     ->helpMarker('ⁱ', '[?]')
 *     ->valueSeparator(', ')
 *     ->optionMarker('◼', '[x]')
 *     ->caret('█', '|'))
 *   ->overrides();
 * @endcode
 *
 * A subclass suits a palette change; the builder suits a change to a few
 * glyphs.
 *
 * @package DrevOps\PhpTui\Theme
 */
final class ThemeBuilder {

  /**
   * The patch every group writes into.
   */
  protected Overrides $overrides;

  /**
   * Construct a builder.
   */
  public function __construct() {
    $this->overrides = new Overrides();
  }

  /**
   * Patch the breadcrumb's elements.
   *
   * @param \Closure $group
   *   Given the breadcrumb's group, states what it draws differently.
   *
   * @return $this
   *   The builder.
   */
  public function breadcrumb(\Closure $group): static {
    $group(new BreadcrumbOverrides($this->overrides));

    return $this;
  }

  /**
   * Patch the legend's elements.
   *
   * @param \Closure $group
   *   Given the legend's group, states what it draws differently.
   *
   * @return $this
   *   The builder.
   */
  public function legend(\Closure $group): static {
    $group(new LegendOverrides($this->overrides));

    return $this;
  }

  /**
   * Patch the field's elements.
   *
   * @param \Closure $group
   *   Given the field's group, states what it draws differently.
   *
   * @return $this
   *   The builder.
   */
  public function field(\Closure $group): static {
    $group(new FieldOverrides($this->overrides));

    return $this;
  }

  /**
   * The patch collected so far.
   *
   * @return \DrevOps\PhpTui\Theme\Override\Overrides
   *   The overrides, holding only the elements that were stated.
   */
  public function overrides(): Overrides {
    return $this->overrides;
  }

}

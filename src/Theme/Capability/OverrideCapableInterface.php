<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme\Capability;

use DrevOps\PhpTui\Theme\Override\Overrides;

/**
 * A theme that takes the elements a consumer states differently.
 *
 * Declaring this lets a theme accept a patch: a few glyphs, a separator or
 * 1 style, stated without writing a class. A theme that does not declare it
 * ignores the patch, so a patch never decides whether a form draws.
 *
 * @package DrevOps\PhpTui\Theme\Capability
 */
interface OverrideCapableInterface {

  /**
   * Take the elements a consumer states differently.
   *
   * @param \DrevOps\PhpTui\Theme\Override\Overrides $overrides
   *   The patch; an element it does not name keeps the theme's own value.
   *
   * @return static
   *   The theme.
   */
  public function overrides(Overrides $overrides): static;

}

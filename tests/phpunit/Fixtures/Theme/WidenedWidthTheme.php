<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Theme;

use DrevOps\PhpTui\Theme\AbstractTheme;
use DrevOps\PhpTui\Theme\ThemeOptions;

/**
 * A theme asking for its width and options in the widest terms PHP allows.
 *
 * A parameter that accepts more than it is given still accepts what it is
 * given, so a theme written this way is one the factory can build.
 */
class WidenedWidthTheme extends AbstractTheme {

  /**
   * Construct a theme.
   *
   * @param float $width
   *   The columns available for the content it lays out.
   * @param object|null $options
   *   Display options.
   */
  public function __construct(float $width, ?object $options = NULL) {
    parent::__construct((int) $width, $options instanceof ThemeOptions ? $options : new ThemeOptions());
  }

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Theme;

use DrevOps\PhpTui\Theme\AbstractTheme;
use DrevOps\PhpTui\Theme\ThemeOptions;

/**
 * Test fixture: a theme whose width may be either of two things, neither one.
 *
 * A parameter declaring alternatives still declares what it will not take, so
 * this is a theme the factory would hand a width to and be refused by.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Theme
 */
class AlternativeWidthTheme extends AbstractTheme {

  /**
   * Construct a theme.
   *
   * @param string|bool $width
   *   Anything but the columns available for the content it lays out.
   * @param \DrevOps\PhpTui\Theme\ThemeOptions $options
   *   Display options.
   */
  public function __construct(string|bool $width, ThemeOptions $options = new ThemeOptions()) {
    parent::__construct(is_string($width) ? (int) $width : 0, $options);
  }

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Theme;

use DrevOps\PhpTui\Theme\AbstractTheme;
use DrevOps\PhpTui\Theme\ThemeOptions;

/**
 * Test fixture: a theme whose width has to be two interfaces at once.
 *
 * Nothing the factory has to offer can be two interfaces at once, so this is
 * the composite a width can never satisfy however it is handed over.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Theme
 */
class IntersectedWidthTheme extends AbstractTheme {

  /**
   * Construct a theme.
   *
   * @param \Countable&\Iterator $width
   *   Anything but the columns available for the content it lays out.
   * @param \DrevOps\PhpTui\Theme\ThemeOptions $options
   *   Display options.
   */
  public function __construct(\Countable&\Iterator $width, ThemeOptions $options = new ThemeOptions()) {
    parent::__construct(count($width), $options);
  }

}

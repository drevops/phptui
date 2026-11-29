<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Theme;

use DrevOps\PhpTui\Theme\AbstractTheme;

/**
 * Test fixture: a theme taking its options as a plain array.
 *
 * An array cannot hold a ThemeOptions, so the factory has no options value it
 * can hand this constructor.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Theme
 */
class ArrayOptionsTheme extends AbstractTheme {

  /**
   * Construct a theme.
   *
   * @param int $width
   *   The columns available for the content it lays out.
   * @param array<string,mixed> $options
   *   Display options keyed by name.
   */
  public function __construct(int $width, array $options = []) {
    parent::__construct($width);
    unset($options);
  }

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Theme;

use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\ThemeOptions;

/**
 * Test fixture: a theme declaring a custom "accent" display option.
 *
 * The option is read back through a method named for the option rather than
 * for the hue, so declaring one does not collide with the palette a theme
 * paints from.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Theme
 */
class AccentOptionTheme extends DefaultTheme {

  /**
   * Construct at a fixed width, taking options only.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeOptions $options
   *   The theme options.
   */
  public function __construct(ThemeOptions $options = new ThemeOptions()) {
    parent::__construct(40, $options);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function optionTypes(): array {
    return [AccentOption::class, ...parent::optionTypes()];
  }

  /**
   * The value of the custom "accent" option.
   *
   * @return \DrevOps\PhpTui\Tests\Fixtures\Theme\Accent
   *   The accent, or cool when unset.
   */
  public function accentOption(): Accent {
    return $this->enumOption(AccentOption::Accent, Accent::class, Accent::Cool);
  }

}

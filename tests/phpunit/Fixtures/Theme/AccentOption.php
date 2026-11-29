<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Theme;

use DrevOps\PhpTui\Theme\ThemeOptionInterface;

/**
 * Test fixture: a display option a custom theme declares.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Theme
 */
enum AccentOption: string implements ThemeOptionInterface {

  case Accent = 'accent';

  /**
   * {@inheritdoc}
   */
  public function allowed(): ?array {
    return Accent::cases();
  }

}

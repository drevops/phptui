<?php

declare(strict_types=1);

namespace Playground\Themes;

use DrevOps\PhpTui\Theme\ThemeOptionInterface;

/**
 * The option the AccentTheme invents: which colour a value is drawn in.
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

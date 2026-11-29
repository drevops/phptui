<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Theme;

use DrevOps\PhpTui\Theme\ThemeOptionInterface;

/**
 * Test fixture: the option a floor theme reads.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Theme
 */
enum LeadOption: string implements ThemeOptionInterface {

  case Lead = 'lead';

  /**
   * {@inheritdoc}
   */
  public function allowed(): ?array {
    return Lead::cases();
  }

}

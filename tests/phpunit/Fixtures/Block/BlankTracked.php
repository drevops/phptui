<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Block;

use DrevOps\PhpTui\Block\AbstractBlock;
use DrevOps\PhpTui\Block\Capability\TrackCapableInterface;
use DrevOps\PhpTui\Theme\ThemeInterface;

/**
 * Test fixture: a block reporting tracked and held lines that draws nothing.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Block
 */
final class BlankTracked extends AbstractBlock implements TrackCapableInterface {

  /**
   * {@inheritdoc}
   */
  public function trackedLine(): int {
    return 0;
  }

  /**
   * {@inheritdoc}
   */
  public function heldLines(): int {
    return 1;
  }

  /**
   * {@inheritdoc}
   */
  public function render(ThemeInterface $theme): string {
    return '';
  }

}

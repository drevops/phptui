<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Fixtures\Block;

use DrevOps\PhpTui\Block\MarkInterface;
use DrevOps\PhpTui\Theme\Override\Glyph;
use DrevOps\PhpTui\Theme\Tone;

/**
 * Test fixture: the marks a packing bench draws beside its crates.
 *
 * Bare has no ASCII stand-in, so it draws nothing in ASCII.
 *
 * @package DrevOps\PhpTui\Tests\Fixtures\Block
 */
enum Crate: string implements MarkInterface {

  case Packed = 'packed';

  case Bruised = 'bruised';

  case Waiting = 'waiting';

  case Bare = 'bare';

  /**
   * {@inheritdoc}
   */
  public function glyph(): Glyph {
    return match ($this) {
      self::Packed => new Glyph('✓', '+'),
      self::Bruised => new Glyph('✗', 'x'),
      self::Waiting => new Glyph('⋯', '~'),
      self::Bare => new Glyph('★', ''),
    };
  }

  /**
   * {@inheritdoc}
   */
  public function tone(): ?Tone {
    return match ($this) {
      self::Packed => Tone::Success,
      self::Bruised => Tone::Error,
      self::Waiting => Tone::Muted,
      self::Bare => NULL,
    };
  }

}

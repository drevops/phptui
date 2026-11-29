<?php

declare(strict_types=1);

namespace Playground\Marks;

use DrevOps\PhpTui\Block\MarkInterface;
use DrevOps\PhpTui\Theme\Override\Glyph;
use DrevOps\PhpTui\Theme\Tone;

/**
 * The marks the packing bench draws beside a crate.
 */
enum CrateMark: string implements MarkInterface {

  case Packed = 'packed';

  case Queued = 'queued';

  /**
   * {@inheritdoc}
   */
  public function glyph(): Glyph {
    return $this === self::Packed ? new Glyph('✓', '+') : new Glyph('·', '.');
  }

  /**
   * {@inheritdoc}
   */
  public function tone(): ?Tone {
    return $this === self::Packed ? Tone::Success : Tone::Muted;
  }

}

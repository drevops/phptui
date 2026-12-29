<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

/**
 * Where a frame narrower than the terminal sits across it.
 *
 * A consumer passes a case as the "halign" theme option; it takes effect in
 * fullscreen mode.
 *
 * @package DrevOps\PhpTui\Theme
 */
enum HAlign: string {

  // The frame sits against the left edge (the default).
  case Left = 'left';

  // The frame centers within the available width.
  case Center = 'center';

  // The frame sits against the right edge.
  case Right = 'right';

}

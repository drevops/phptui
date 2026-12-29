<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

/**
 * Where a frame shorter than the terminal sits down it.
 *
 * A consumer passes a case as the "valign" theme option; it takes effect in
 * fullscreen mode.
 *
 * @package DrevOps\PhpTui\Theme
 */
enum VAlign: string {

  // The frame sits against the top edge (the default).
  case Top = 'top';

  // The frame centers within the available height.
  case Middle = 'middle';

  // The frame sits against the bottom edge.
  case Bottom = 'bottom';

}

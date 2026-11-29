<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen;

/**
 * A piece of the standard furniture a session puts on a screen.
 *
 * A layout names no block, so the layout states the region for each piece, 1
 * piece at a time. A lookup by region name would silently lose a piece in a
 * layout that names its regions differently. A layout that keeps no place for
 * a piece states that too.
 *
 * @package DrevOps\PhpTui\Screen
 */
enum Furniture {

  // The trail of panels entered to get where the cursor is.
  case Trail;

  // The form itself: the current panel, and the buttons that end it.
  case Body;

  // The keys that apply right now.
  case Keys;

}

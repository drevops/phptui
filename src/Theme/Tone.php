<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

/**
 * The role a run of text plays, which the theme maps to a colour.
 *
 * A block names the role and never the colour, so a theme repaints every run
 * of one role by repainting its hue.
 *
 * @package DrevOps\PhpTui\Theme
 */
enum Tone: string {

  // Something in progress, picked or pointed at.
  case Accent = 'accent';

  // Something finished as intended.
  case Success = 'success';

  // Something that needs attention but did not fail.
  case Warning = 'warning';

  // Something that failed.
  case Error = 'error';

  // Something quieter than the text around it.
  case Muted = 'muted';

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen;

/**
 * The 2 ways a form ends from the buttons that end it.
 *
 * Submit answers for the fields that are owed an answer, and Cancel never
 * does. The 2 cases differ in nothing else.
 *
 * @package DrevOps\PhpTui\Screen
 */
enum Ending: string {

  // The form is finished, and its answers stand.
  case Submit = 'submit';

  // The form is abandoned, and its answers are never asked for.
  case Cancel = 'cancel';

}

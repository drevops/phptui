<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen;

/**
 * The 2 ways a form ends from the buttons that end it.
 *
 * Submit finishes the form when every required field that is active has an
 * answer. Cancel abandons it without that check. On a dialog, neither checks:
 * Submit keeps the edits, and Cancel restores the answers the dialog opened
 * with.
 *
 * @package DrevOps\PhpTui\Screen
 */
enum Ending: string {

  // The form is finished, and its answers stand.
  case Submit = 'submit';

  // The form is abandoned, even when a required field has no answer.
  case Cancel = 'cancel';

}

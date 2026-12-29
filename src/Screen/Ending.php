<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen;

/**
 * The 2 ways a form ends from the buttons that end it.
 *
 * Submit checks that every required field has an answer, then keeps the
 * answers. Cancel checks nothing and discards the edits.
 *
 * @package DrevOps\PhpTui\Screen
 */
enum Ending: string {

  // The form is finished, and its answers stand.
  case Submit = 'submit';

  // The form is abandoned, and its edits are discarded.
  case Cancel = 'cancel';

}

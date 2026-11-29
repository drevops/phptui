<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

/**
 * Which of its 2 shapes a field is drawing.
 *
 * 1 field owns both. The label and the selector stay in place across them and
 * only the value region changes shape, so a field in edit mode is still 1 row
 * of its panel.
 *
 * @package DrevOps\PhpTui\Block
 */
enum Mode: string {

  // 1 line, carrying the answer.
  case View = 'view';

  // Open, collecting the answer.
  case Edit = 'edit';

}

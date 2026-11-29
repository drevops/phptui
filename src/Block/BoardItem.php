<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

/**
 * What one entry of a board draws.
 *
 * @package DrevOps\PhpTui\Block
 */
enum BoardItem: string {

  // A rule across the frame.
  case Rule = 'rule';

  // Parts drawn one after another.
  case Line = 'line';

  // Cells aligned in columns with the other rows of the board.
  case Row = 'row';

  // Cells aligned as a row, then a divider and parts beside them.
  case Pair = 'pair';

  // Parts at the left of the frame and parts against its right edge.
  case Spread = 'spread';

}

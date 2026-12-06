<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

/**
 * One piece of the guide a listing draws before a child row.
 *
 * @package DrevOps\PhpTui\Block
 */
enum Guide: string {

  // A child with a sibling after it.
  case Branch = 'branch';

  // The last child of its parent.
  case Last = 'last';

  // An ancestor's line, carried past the rows under one of its children.
  case Through = 'through';

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen\Layout;

/**
 * The regions the shipped layouts declare.
 *
 * A grid's windows are numbered rather than named, so they are reached through
 * {@see GridLayout::window()} instead.
 *
 * @package DrevOps\PhpTui\Screen\Layout
 */
enum RegionName: string implements RegionNameInterface {

  // The trail conventionally goes here.
  case Header = 'header';

  // The form conventionally goes here.
  case Content = 'content';

  // The keys on offer conventionally go here.
  case Footer = 'footer';

  case Left = 'left';
  case Right = 'right';

  // A grid's rows declared before its first window.
  case Above = 'above';

  // A grid's rows declared after its last window.
  case Below = 'below';

}

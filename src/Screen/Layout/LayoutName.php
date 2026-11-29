<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen\Layout;

/**
 * The names of the shipped layouts.
 *
 * Each backing value is the kebab-case name of a layout class beside this
 * one, less its "Layout" suffix.
 *
 * @package DrevOps\PhpTui\Screen\Layout
 */
enum LayoutName: string implements LayoutNameInterface {

  case Default = 'default';
  case Panel = 'panel';
  case TwoColumn = 'two-column';

}

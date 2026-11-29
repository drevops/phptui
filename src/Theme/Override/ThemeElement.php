<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme\Override;

/**
 * The elements an override can patch, named after the method that draws them.
 *
 * A closed set: each fluent call on a group names 1 case, so an override for
 * an unknown element is a type error and never a silent no-op.
 *
 * @package DrevOps\PhpTui\Theme\Override
 */
enum ThemeElement: string {

  case BreadcrumbSeparator = 'breadcrumbSeparator';

  case LegendKey = 'legendKey';

  case LegendSeparator = 'legendSeparator';

  case FieldSelector = 'fieldSelector';

  case FieldHelpMarker = 'fieldHelpMarker';

  case FieldValueSeparator = 'fieldValueSeparator';

  case FieldOptionSelector = 'fieldOptionSelector';

  case FieldOptionMarker = 'fieldOptionMarker';

  case FieldCaret = 'fieldCaret';

}

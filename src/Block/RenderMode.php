<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

/**
 * Where a field's editor is drawn: inline in the panel, or on its own screen.
 *
 * An inline field expands its editor in place on the panel when activated, so
 * a value changes without leaving the panel. The editor is the field's own
 * view, driven by its own keys, and collapses to a 1-line summary on accept or
 * cancel.
 *
 * A standalone field opens that same editor full-screen, which suits a field
 * that needs the whole viewport. Fields are inline by default; a consumer opts
 * a field out with the builder's standalone() method.
 *
 * @package DrevOps\PhpTui\Block
 */
enum RenderMode {

  case Inline;
  case Standalone;

}

<?php

declare(strict_types=1);

namespace Playground\Themes;

use DrevOps\PhpTui\Theme\AbstractTheme;
use DrevOps\PhpTui\Utils\Strings;

/**
 * A theme built on the floor rather than on the default one.
 *
 * AbstractTheme implements every element and declares no capability, so it
 * returns the strings it was given and ASCII marks. A driver checks for each
 * capability, so a subclass that declares none gets no colour, no glyph outside
 * ASCII, no frame, no blank row between blocks and no wash behind a dialog.
 *
 * A theme needs nothing more, so a form renders in a terminal without colour
 * and Unicode.
 */
final class PlainTheme extends AbstractTheme {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldSelector(bool $selected): string {
    // 2 plain characters: an element on the floor takes and hands back
    // scalars, so a mark it invents has to read with no colour behind it.
    return $selected ? '=>' : '  ';
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function panelTitle(string $text): string {
    // A title arrives already translated, so the case fold has to reach past
    // ASCII: strtoupper() would leave every non-Latin title untouched.
    return Strings::upper($text);
  }

}

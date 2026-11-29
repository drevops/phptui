<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme\Capability;

/**
 * A theme that draws the markdown subset rather than the markers themselves.
 *
 * Links are recognised whatever a theme declares, because a link target is an
 * address and not decoration. Emphasis, code and lists are styling, so a theme
 * that declares this draws them and any other theme leaves the literal text.
 *
 * @package DrevOps\PhpTui\Theme\Capability
 */
interface MarkdownCapableInterface {

  /**
   * Whether the markdown subset is drawn rather than left as literal text.
   *
   * @return bool
   *   TRUE when it is drawn.
   */
  public function isMarkdown(): bool;

}

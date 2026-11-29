<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

use DrevOps\PhpTui\Block\Element\MarkupElementsInterface;
use DrevOps\PhpTui\Terminal\Markup as Parser;
use DrevOps\PhpTui\Terminal\MarkupSegment;
use DrevOps\PhpTui\Terminal\MarkupType;
use DrevOps\PhpTui\Theme\Capability\MarkdownCapableInterface;

/**
 * Text a reader reads, drawn 1 span at a time.
 *
 * A passage mixes styles: emphasis, code and links. It is parsed into spans
 * and each span is drawn by the element that owns it, so a theme restyles
 * emphasis in every passage at once.
 *
 * Prose is not a block. Several blocks carry a passage - a field's
 * explanation, a standing note, the long text behind a help key - and none of
 * them owns how a passage is drawn.
 *
 * @package DrevOps\PhpTui\Block
 */
final class Prose {

  /**
   * Draw a passage, 1 physical line per source line.
   *
   * @param string $source
   *   The passage; newlines separate physical lines.
   * @param \DrevOps\PhpTui\Block\Element\MarkupElementsInterface $theme
   *   The theme, narrowed to the elements that draw a span.
   * @param \Closure|null $plain
   *   An `fn (string $text): string` drawing the spans that carry no markup of
   *   their own, so a block keeps the element it is read through; NULL draws
   *   them as a line of markup.
   *
   * @return list<string>
   *   The drawn lines.
   */
  public static function lines(string $source, MarkupElementsInterface $theme, ?\Closure $plain = NULL): array {
    $plain ??= $theme->markupLine(...);
    $lines = [];

    foreach (Parser::parse($source, self::markdown($theme)) as $line) {
      $drawn = $line->isBullet ? $plain($theme->markupBullet() . ' ') : '';

      foreach ($line->segments as $segment) {
        $drawn .= self::span($segment, $theme, $plain);
      }

      $lines[] = $drawn;
    }

    return $lines;
  }

  /**
   * Draw 1 span with the element that owns it.
   *
   * @param \DrevOps\PhpTui\Terminal\MarkupSegment $segment
   *   The span.
   * @param \DrevOps\PhpTui\Block\Element\MarkupElementsInterface $theme
   *   The theme.
   * @param \Closure $plain
   *   What draws a span carrying no markup of its own.
   *
   * @return string
   *   The drawn span.
   */
  protected static function span(MarkupSegment $segment, MarkupElementsInterface $theme, \Closure $plain): string {
    return match ($segment->type) {
      MarkupType::Bold => $theme->markupStrong($segment->text),
      MarkupType::Emphasis => $theme->markupEmphasis($segment->text),
      MarkupType::Code => $theme->markupCode($segment->text),
      MarkupType::Link => $theme->markupLink($segment->text, $segment->url),
      // Every link is a separate span, so plain text takes only the style of
      // the surrounding text.
      MarkupType::Text => $plain($segment->text),
    };
  }

  /**
   * Whether the theme draws the markdown subset or leaves it literal.
   *
   * @param \DrevOps\PhpTui\Block\Element\MarkupElementsInterface $theme
   *   The theme.
   *
   * @return bool
   *   TRUE when it draws it.
   */
  protected static function markdown(MarkupElementsInterface $theme): bool {
    return $theme instanceof MarkdownCapableInterface && $theme->isMarkdown();
  }

}

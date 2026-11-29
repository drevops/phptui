<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

use DrevOps\PhpTui\Block\Element\BoardElementsInterface;
use DrevOps\PhpTui\Terminal\Ansi;

/**
 * Draws runs of board parts and lines cells up in columns.
 *
 * A part is plain text, styled text, a mark or a spinner. A cell is a run of
 * parts drawn 1 space apart. The width of each column is measured on the
 * drawn text with escapes ignored, so styling cannot shift a column.
 *
 * Text parts are sanitized and their line breaks folded to spaces, so text
 * read from outside cannot move the cursor, restyle the screen or break a
 * column.
 *
 * @package DrevOps\PhpTui\Block
 */
final class Cells {

  /**
   * The spaces between two columns.
   */
  public const int GAP = 2;

  /**
   * Turn each cell into a list of parts.
   *
   * @param list<array<int|string, string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>|string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner> $cells
   *   The cells: a part, or a list of parts.
   *
   * @return list<list<string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner>>
   *   The cells as lists.
   */
  public static function parts(array $cells): array {
    return array_map(static fn(array|string|Styled|MarkInterface|Spinner $cell): array => is_array($cell) ? array_values($cell) : [$cell], $cells);
  }

  /**
   * Draw a run of parts through the theme.
   *
   * @param \DrevOps\PhpTui\Block\Element\BoardElementsInterface $elements
   *   The theme.
   * @param list<string|\DrevOps\PhpTui\Block\Styled|\DrevOps\PhpTui\Block\MarkInterface|\DrevOps\PhpTui\Block\Spinner> $parts
   *   The parts.
   * @param string $separator
   *   What goes between two parts.
   * @param int $frame
   *   The frame a spinner is drawn at.
   *
   * @return string
   *   The drawn parts, joined.
   */
  public static function draw(BoardElementsInterface $elements, array $parts, string $separator, int $frame): string {
    $texts = [];

    foreach ($parts as $part) {
      $text = match (TRUE) {
        is_string($part) => $elements->boardText(self::clean($part)),
        $part instanceof Styled => $elements->boardText(self::clean($part->text), $part->tone, $part->isStrong),
        $part instanceof Spinner => $elements->boardSpinner($frame),
        default => $elements->boardMark(self::clean($part->glyph()->glyph), self::clean($part->glyph()->ascii), $part->tone()),
      };

      // A mark with no stand-in in ASCII would otherwise leave a doubled
      // separator. A plain string is kept, so an empty one can still pad.
      if (!is_string($part) && Ansi::width($text) === 0) {
        continue;
      }

      $texts[] = $text;
    }

    return implode($separator, $texts);
  }

  /**
   * Measure the columns of drawn rows.
   *
   * @param list<list<string>> $rows
   *   The drawn cells of each row.
   *
   * @return array<int,int>
   *   The width of each column, by position.
   */
  public static function widths(array $rows): array {
    $widths = [];

    foreach ($rows as $cells) {
      foreach ($cells as $column => $cell) {
        $widths[$column] = max($widths[$column] ?? 0, Ansi::width($cell));
      }
    }

    return $widths;
  }

  /**
   * Draw a row: each cell padded to its column, trailing spaces trimmed.
   *
   * @param list<string> $cells
   *   The drawn cells.
   * @param array<int,int> $widths
   *   The width of each column.
   *
   * @return string
   *   The line.
   */
  public static function line(array $cells, array $widths): string {
    $line = '';
    $last = count($cells) - 1;

    foreach ($cells as $column => $cell) {
      $pad = $column < $last ? max(0, ($widths[$column] ?? 0) - Ansi::width($cell)) + self::GAP : 0;
      $line .= $cell . str_repeat(' ', $pad);
    }

    return rtrim($line, ' ');
  }

  /**
   * Sanitize text and fold its line breaks and tabs to spaces.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   Text that draws on one line at its counted width.
   */
  protected static function clean(string $text): string {
    return str_replace(["\n", "\t"], ' ', Ansi::sanitize($text));
  }

}

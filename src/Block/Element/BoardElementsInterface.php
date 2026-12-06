<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block\Element;

use DrevOps\PhpTui\Block\Guide;
use DrevOps\PhpTui\Theme\Tone;

/**
 * The elements the board block composes.
 *
 * The board lines its parts up in columns and owns every space between them.
 * Each part's colour, weight and glyph comes from here, so a board drawn with
 * colour off or in ASCII keeps its columns.
 *
 * @package DrevOps\PhpTui\Block\Element
 */
interface BoardElementsInterface {

  /**
   * Style a run of text.
   *
   * @param string $text
   *   The text.
   * @param \DrevOps\PhpTui\Theme\Tone|null $tone
   *   The role it plays, or NULL for plain text.
   * @param bool $strong
   *   Whether it is weighted above the text around it.
   *
   * @return string
   *   The styled text.
   */
  public function boardText(string $text, ?Tone $tone = NULL, bool $strong = FALSE): string;

  /**
   * Draw a mark in its tone.
   *
   * @param string $glyph
   *   The glyph.
   * @param string $ascii
   *   Its ASCII stand-in, which may be empty.
   * @param \DrevOps\PhpTui\Theme\Tone|null $tone
   *   The role it plays, or NULL for plain text.
   *
   * @return string
   *   Whichever of the two the terminal draws, styled.
   */
  public function boardMark(string $glyph, string $ascii, ?Tone $tone = NULL): string;

  /**
   * The spinner glyph for a frame.
   *
   * @param int $frame
   *   The frame number, which may run past the end and wrap.
   *
   * @return string
   *   The styled glyph.
   */
  public function boardSpinner(int $frame): string;

  /**
   * The mark standing between a pair's row and the parts beside it.
   *
   * @return string
   *   The styled mark.
   */
  public function boardDivider(): string;

  /**
   * The mark in a listing's gutter, on the selected row or on any other.
   *
   * Both marks take the same width, so the rows stay aligned as the
   * selection moves.
   *
   * @param bool $selected
   *   Whether the row is the selected one.
   *
   * @return string
   *   The styled mark.
   */
  public function boardSelector(bool $selected): string;

  /**
   * A line across the content width.
   *
   * @return string
   *   The styled rule.
   */
  public function boardRule(): string;

  /**
   * The mark ending a line cut at the content width.
   *
   * @return string
   *   The styled mark.
   */
  public function boardEllipsis(): string;

  /**
   * One piece of the guide drawn before a child row of a listing.
   *
   * The branch and the last piece take the same width, so siblings stay
   * aligned whichever of the two each one draws.
   *
   * @param \DrevOps\PhpTui\Block\Guide $guide
   *   The piece.
   *
   * @return string
   *   The styled piece.
   */
  public function boardGuide(Guide $guide): string;

}

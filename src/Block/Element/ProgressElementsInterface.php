<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block\Element;

/**
 * The elements the progress block composes.
 *
 * The indicator shows what the work is doing, and the mark shows whether the
 * cursor is on the row that starts it. The mark is an element of its own and a
 * glyph, so a terminal drawing no colour still shows it.
 *
 * @package DrevOps\PhpTui\Block\Element
 */
interface ProgressElementsInterface {

  /**
   * The mark saying the work has focus.
   *
   * @param bool $selected
   *   Whether the cursor is on it.
   *
   * @return string
   *   The styled mark, or the gap standing in its place.
   */
  public function progressSelector(bool $selected): string;

  /**
   * Style the caption naming the work.
   *
   * @param string $text
   *   The caption.
   *
   * @return string
   *   The styled caption.
   */
  public function progressCaption(string $text): string;

  /**
   * The spinner glyph for a frame.
   *
   * Takes the frame rather than a glyph, so the theme owns both the characters
   * and how many there are - a Unicode theme can use 10 frames where an ASCII
   * one cycles 4.
   *
   * @param int $frame
   *   The frame number, which may run past the end and wrap.
   *
   * @return string
   *   The styled glyph.
   */
  public function progressSpinner(int $frame): string;

  /**
   * The filled and empty run of a bar.
   *
   * @param int $filled
   *   The cells filled.
   * @param int $width
   *   The cells the whole run takes.
   *
   * @return string
   *   The styled run.
   */
  public function progressTrack(int $filled, int $width): string;

  /**
   * Style the tally beside a bar.
   *
   * @param int $current
   *   The steps done.
   * @param int $total
   *   The steps there are.
   *
   * @return string
   *   The styled tally.
   */
  public function progressCount(int $current, int $total): string;

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block\Element;

/**
 * The elements the actions block composes.
 *
 * The framing around a label belongs here and not in the block: a theme that
 * frames a button differently changes 1 method, and the block knows only that
 * it has labels and 1 of them would be pressed.
 *
 * The cursor position and the button it would press are 2 elements. The mark
 * shows the first as on every other row a cursor can be on, and it is a glyph
 * because the second is a colour treatment a terminal without colour cannot
 * draw.
 *
 * The reason the submit is withheld is an element here and not a note drawn
 * by another block, so nothing is drawn between the reason and the buttons.
 *
 * @package DrevOps\PhpTui\Block\Element
 */
interface ActionsElementsInterface {

  /**
   * The mark saying the buttons have focus.
   *
   * @param bool $selected
   *   Whether the cursor is on them.
   *
   * @return string
   *   The styled mark, or the gap standing in its place.
   */
  public function actionSelector(bool $selected): string;

  /**
   * Style a button that would not be pressed.
   *
   * @param string $label
   *   The label.
   *
   * @return string
   *   The styled button.
   */
  public function actionButton(string $label): string;

  /**
   * Style the button that would be pressed.
   *
   * @param string $label
   *   The label.
   *
   * @return string
   *   The styled button.
   */
  public function actionSelected(string $label): string;

  /**
   * The gap standing between two buttons.
   *
   * @return string
   *   The styled separator.
   */
  public function actionSeparator(): string;

  /**
   * Style the reason the form cannot be ended yet.
   *
   * @param string $reason
   *   The reason.
   *
   * @return string
   *   The styled reason.
   */
  public function actionRefusal(string $reason): string;

}

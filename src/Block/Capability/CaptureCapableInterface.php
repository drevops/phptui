<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block\Capability;

use DrevOps\PhpTui\Block\Mode;
use DrevOps\PhpTui\Input\Key;

/**
 * A block that opens in place to capture something, then closes again.
 *
 * 1 block owns both shapes: the settled one drawn on a single line, and the
 * open one drawn in the space right of its label. Input being typed is a draft
 * and not an answer, so closing without accepting leaves the answer unchanged.
 *
 * Opening gives the space right of the label to an editor that collects.
 * While open, the block's keys are the editor's keys and the draft is the
 * editor's value; closing decides whether the draft becomes the answer.
 *
 * @package DrevOps\PhpTui\Block\Capability
 */
interface CaptureCapableInterface {

  /**
   * Which of its two shapes this block is drawing.
   *
   * @return \DrevOps\PhpTui\Block\Mode
   *   The mode.
   */
  public function mode(): Mode;

  /**
   * Open this block to capture something.
   *
   * @return static
   *   The block.
   */
  public function open(): static;

  /**
   * Close this block, discarding whatever was being typed.
   *
   * @return static
   *   The block.
   *
   * @phpstan-impure
   */
  public function close(): static;

  /**
   * Set what is being typed, before it is accepted.
   *
   * @param mixed $draft
   *   The draft.
   *
   * @return static
   *   The block.
   */
  public function draft(mixed $draft): static;

  /**
   * Send a key to what this block opened onto.
   *
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key.
   *
   * @return bool
   *   TRUE when something took it, FALSE when nothing is open to take it.
   */
  public function capture(Key $key): bool;

}

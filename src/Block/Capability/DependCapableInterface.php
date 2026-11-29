<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block\Capability;

use DrevOps\PhpTui\Condition\ConditionInterface;

/**
 * A block that appears or disappears depending on other answers.
 *
 * The condition decides whether the block is part of the form, not only
 * whether it is on screen: a block its condition hides is never asked for,
 * drawn or not.
 *
 * The condition is evaluated against the answers collected so far, because a
 * dependency can only refer to other answers.
 *
 * The nesting depth belongs here too, with 1 link per rule in the chain
 * leading to the block. A block with no condition depends on no answer, so it
 * has no chain to count.
 *
 * {@see DependCapableTrait} carries the default implementation.
 *
 * @package DrevOps\PhpTui\Block\Capability
 */
interface DependCapableInterface {

  /**
   * Decide whether this block is there at all.
   *
   * @param \Closure|\DrevOps\PhpTui\Condition\ConditionInterface $when
   *   A declared condition matched against the answers, or an
   *   `fn (array<string,mixed> $answers): bool` deciding for itself.
   *
   * @return static
   *   The block.
   */
  public function when(\Closure|ConditionInterface $when): static;

  /**
   * What decides whether this block is there at all.
   *
   * @return \Closure|\DrevOps\PhpTui\Condition\ConditionInterface|null
   *   The condition, or NULL when the block is always there.
   */
  public function condition(): \Closure|ConditionInterface|null;

  /**
   * Whether this block is there.
   *
   * @param array<string,mixed> $answers
   *   The answers collected so far, keyed by the id each is held under.
   *
   * @return bool
   *   TRUE when it is.
   */
  public function appliesTo(array $answers = []): bool;

  /**
   * Say how many answers had to be given before this block is there at all.
   *
   * A rule may name a question on any panel, and a section carries what it
   * holds, so the depth depends on the whole form and not on the block or its
   * panel. It is computed once the tree is finished and stored here.
   *
   * @param int $depth
   *   The links in the chain of rules leading to this block; zero for one that
   *   is always there.
   *
   * @return static
   *   The block.
   */
  public function nest(int $depth): static;

  /**
   * How many answers had to be given before this block is there at all.
   *
   * @return int
   *   The links in the chain, zero for a block that is always there.
   */
  public function nesting(): int;

  /**
   * Take this block off the screen, because the answers say it is not there.
   *
   * Whether it is there is decided against the answers, and a block does not
   * hold them. The block is therefore told to hide, separately from the
   * decision.
   *
   * @return static
   *   The block.
   */
  public function hide(): static;

  /**
   * Put this block back on the screen.
   *
   * @return static
   *   The block.
   */
  public function reveal(): static;

  /**
   * Whether this block is off the screen.
   *
   * @return bool
   *   TRUE when it is.
   */
  public function isHidden(): bool;

}

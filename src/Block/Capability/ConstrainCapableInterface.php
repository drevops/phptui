<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block\Capability;

use DrevOps\PhpTui\Block\DateBounds;
use DrevOps\PhpTui\Block\NumberBounds;
use DrevOps\PhpTui\Block\SelectionBounds;
use DrevOps\PhpTui\Block\Weekday;

/**
 * A block that states what it will accept before a value is offered.
 *
 * A stated bound and a refusal share 1 line on screen, so they never appear
 * together. The bound is the one that is true before anything has been
 * offered.
 *
 * A bound has 2 parts: the phrase a person reads, and the bounds object a
 * value is measured against. Every surface measures with the same object, so
 * the panel, the headless path and the schema agree on what is in range.
 *
 * @package DrevOps\PhpTui\Block\Capability
 */
interface ConstrainCapableInterface {

  /**
   * State what this block will accept.
   *
   * @param string $constraint
   *   The constraint, as an unframed phrase its caller wraps.
   *
   * @return static
   *   The block.
   */
  public function constrain(string $constraint): static;

  /**
   * What this block will accept.
   *
   * @return string|null
   *   The constraint, or NULL when it states none.
   */
  public function constraint(): ?string;

  /**
   * Bound how small a number may be.
   *
   * @param int $min
   *   The inclusive minimum.
   *
   * @return static
   *   The block.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the minimum exceeds a declared maximum.
   */
  public function min(int $min): static;

  /**
   * Bound how large a number may be.
   *
   * @param int $max
   *   The inclusive maximum.
   *
   * @return static
   *   The block.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the maximum is below a declared minimum.
   */
  public function max(int $max): static;

  /**
   * Set the increment a number moves by on the keyboard.
   *
   * @param int $step
   *   The Up/Down increment.
   *
   * @return static
   *   The block.
   */
  public function step(int $step): static;

  /**
   * How large a number may be.
   *
   * @return \DrevOps\PhpTui\Block\NumberBounds|null
   *   The bounds, or NULL when the magnitude is unbounded.
   */
  public function numberBounds(): ?NumberBounds;

  /**
   * Bound how early a date may be.
   *
   * @param \DateTimeImmutable $date
   *   The inclusive earliest date.
   *
   * @return static
   *   The block.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the date falls after a declared latest date.
   */
  public function minDate(\DateTimeImmutable $date): static;

  /**
   * Bound how late a date may be.
   *
   * @param \DateTimeImmutable $date
   *   The inclusive latest date.
   *
   * @return static
   *   The block.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the date falls before a declared earliest date.
   */
  public function maxDate(\DateTimeImmutable $date): static;

  /**
   * Set the day the calendar week begins on.
   *
   * @param \DrevOps\PhpTui\Block\Weekday $weekday
   *   The week-start day.
   *
   * @return static
   *   The block.
   */
  public function weekStart(Weekday $weekday): static;

  /**
   * How early or late a date may be.
   *
   * @return \DrevOps\PhpTui\Block\DateBounds|null
   *   The bounds, or NULL when the range is unbounded.
   */
  public function dateBounds(): ?DateBounds;

  /**
   * Bound how few values a list may hold.
   *
   * @param int $min
   *   The inclusive minimum count, at least 1.
   *
   * @return static
   *   The block.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the count is below 1 or exceeds a declared maximum.
   */
  public function minSelections(int $min): static;

  /**
   * Bound how many values a list may hold.
   *
   * @param int $max
   *   The inclusive maximum count, at least 1.
   *
   * @return static
   *   The block.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the count is below 1 or below a declared minimum.
   */
  public function maxSelections(int $max): static;

  /**
   * How many values a list may hold.
   *
   * @return \DrevOps\PhpTui\Block\SelectionBounds|null
   *   The bounds, or NULL when the count is unbounded.
   */
  public function selectionBounds(): ?SelectionBounds;

  /**
   * The first bound a value falls outside, as a fragment.
   *
   * @param mixed $value
   *   The candidate value.
   *
   * @return string|null
   *   The fragment (e.g. "between 1 and 10", "at least 2 items"), or NULL when
   *   the value is in range or nothing bounds it.
   */
  public function boundsViolation(mixed $value): ?string;

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Translation\Translator;

/**
 * Optional minimum and maximum selection counts for a multi-value field.
 *
 * Either bound may be unset (NULL), leaving that side open. The count
 * arithmetic and the human phrase are defined only here, so the interactive
 * field, a headless collection and the answer-set validator all agree. The
 * class mirrors {@see NumberBounds}, and constrains how many values a list
 * holds instead of the magnitude of a single number.
 *
 * @package DrevOps\PhpTui\Block
 */
final readonly class SelectionBounds {

  /**
   * Construct selection bounds.
   *
   * @param int|null $min
   *   The inclusive minimum number of selections, or NULL for no floor.
   * @param int|null $max
   *   The inclusive maximum number of selections, or NULL for no ceiling.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a declared bound is below 1 (a count bound below 1 is
   *   meaningless; omit the bound instead), or the minimum exceeds the maximum.
   */
  public function __construct(
    public ?int $min = NULL,
    public ?int $max = NULL,
  ) {
    if ($this->min !== NULL && $this->min < 1) {
      throw new FormException(Translator::t('Selection bounds declare a minimum of @min below one.', [
        '@min' => $this->min,
      ]));
    }

    if ($this->max !== NULL && $this->max < 1) {
      throw new FormException(Translator::t('Selection bounds declare a maximum of @max below one.', [
        '@max' => $this->max,
      ]));
    }

    if ($this->min !== NULL && $this->max !== NULL && $this->min > $this->max) {
      throw new FormException(Translator::t('Selection bounds declare a minimum of @min above the maximum of @max.', [
        '@min' => $this->min,
        '@max' => $this->max,
      ]));
    }
  }

  /**
   * Whether a selection count is within the bounds.
   *
   * @param int $count
   *   The number of selections.
   *
   * @return bool
   *   TRUE when the count is within both declared bounds.
   */
  public function contains(int $count): bool {
    if ($count < 0) {
      return FALSE;
    }

    if ($this->min !== NULL && $count < $this->min) {
      return FALSE;
    }

    return $this->max === NULL || $count <= $this->max;
  }

  /**
   * The count phrase for a value that violates the bounds, else NULL.
   *
   * Narrows the value to a list, then returns the human count phrase when the
   * number of distinct items is out of range. A non-list value is outside this
   * object's scope and passes.
   *
   * @param mixed $value
   *   The value to test.
   *
   * @return string|null
   *   The count phrase (e.g. "at least 2 items") when out of range, else NULL.
   */
  public function violation(mixed $value): ?string {
    if (!is_array($value)) {
      return NULL;
    }

    $distinct = [];

    foreach ($value as $index => $item) {
      $distinct[is_scalar($item) ? 'item:' . $item : 'index:' . $index] = TRUE;
    }

    return $this->contains(count($distinct)) ? NULL : $this->describe();
  }

  /**
   * The human count phrase, e.g. "at least 2 items" or "exactly 3 items".
   *
   * @return string
   *   The phrase, or an empty string when neither bound is declared.
   */
  public function describe(): string {
    if ($this->min !== NULL && $this->max !== NULL) {
      if ($this->min === $this->max) {
        return Translator::formatPlural($this->min, 'exactly 1 item', 'exactly @count items');
      }

      // A range spans 2 distinct bounds, so the noun is always plural.
      return Translator::t('between @min and @max items', ['@min' => $this->min, '@max' => $this->max]);
    }

    if ($this->min !== NULL) {
      return Translator::formatPlural($this->min, 'at least 1 item', 'at least @count items');
    }

    if ($this->max !== NULL) {
      return Translator::formatPlural($this->max, 'at most 1 item', 'at most @count items');
    }

    return '';
  }

}

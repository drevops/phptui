<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Condition;

/**
 * A leaf condition: a field reference and 1 operator.
 *
 * Built with a factory per operator - `Condition::eq('profile', 'custom')`,
 * {@see ne()}, {@see in()}, {@see contains()} - or {@see truthy()} to test the
 * field for a set, non-empty value. Compose conditions with {@see all()},
 * {@see any()} and {@see not()}.
 *
 * @package DrevOps\PhpTui\Condition
 */
final readonly class Condition implements ConditionInterface {

  /**
   * Construct a leaf condition.
   *
   * @param string $field
   *   The field id the condition references.
   * @param \DrevOps\PhpTui\Condition\ConditionOperator $operator
   *   How the field value is compared.
   * @param mixed $operand
   *   The value the field value is compared with; NULL for a truthy test.
   */
  protected function __construct(public string $field, protected ConditionOperator $operator, protected mixed $operand = NULL) {
  }

  /**
   * A condition matching when the field value equals a value.
   *
   * @param string $field
   *   The field id.
   * @param mixed $value
   *   The value; a scalar matches its string form.
   *
   * @return self
   *   The condition.
   */
  public static function eq(string $field, mixed $value): self {
    return new self($field, ConditionOperator::Eq, $value);
  }

  /**
   * A condition matching when the field value does not equal a value.
   *
   * @param string $field
   *   The field id.
   * @param mixed $value
   *   The value; a scalar matches its string form.
   *
   * @return self
   *   The condition.
   */
  public static function ne(string $field, mixed $value): self {
    return new self($field, ConditionOperator::Ne, $value);
  }

  /**
   * A condition matching when the field value equals any member of a list.
   *
   * @param string $field
   *   The field id.
   * @param list<mixed> $values
   *   The candidate values.
   *
   * @return self
   *   The condition.
   */
  public static function in(string $field, array $values): self {
    return new self($field, ConditionOperator::In, $values);
  }

  /**
   * A condition matching when the field's list or string contains a value.
   *
   * @param string $field
   *   The field id.
   * @param mixed $value
   *   A list member to find, or a substring of a scalar value.
   *
   * @return self
   *   The condition.
   */
  public static function contains(string $field, mixed $value): self {
    return new self($field, ConditionOperator::Contains, $value);
  }

  /**
   * A condition matching when the field value is set and not empty.
   *
   * NULL, FALSE, an empty string and an empty list do not match.
   *
   * @param string $field
   *   The field id.
   *
   * @return self
   *   The condition.
   */
  public static function truthy(string $field): self {
    return new self($field, ConditionOperator::Truthy);
  }

  /**
   * A composite matching when every condition matches.
   *
   * @param \DrevOps\PhpTui\Condition\ConditionInterface ...$conditions
   *   The conditions to combine.
   *
   * @return \DrevOps\PhpTui\Condition\CompositeCondition
   *   The composite condition.
   */
  public static function all(ConditionInterface ...$conditions): CompositeCondition {
    return new CompositeCondition(CompositeOperator::All, array_values($conditions));
  }

  /**
   * A composite matching when at least 1 condition matches.
   *
   * @param \DrevOps\PhpTui\Condition\ConditionInterface ...$conditions
   *   The conditions to combine.
   *
   * @return \DrevOps\PhpTui\Condition\CompositeCondition
   *   The composite condition.
   */
  public static function any(ConditionInterface ...$conditions): CompositeCondition {
    return new CompositeCondition(CompositeOperator::Any, array_values($conditions));
  }

  /**
   * A composite matching when the condition does not match.
   *
   * @param \DrevOps\PhpTui\Condition\ConditionInterface $condition
   *   The condition to negate.
   *
   * @return \DrevOps\PhpTui\Condition\CompositeCondition
   *   The composite condition.
   */
  public static function not(ConditionInterface $condition): CompositeCondition {
    return new CompositeCondition(CompositeOperator::Not, [$condition]);
  }

  /**
   * {@inheritdoc}
   */
  public function matches(array $answers): bool {
    $value = $answers[$this->field] ?? NULL;

    return match ($this->operator) {
      ConditionOperator::Eq => $this->equals($value, $this->operand),
      ConditionOperator::Ne => !$this->equals($value, $this->operand),
      ConditionOperator::In => is_array($this->operand) && $this->listIncludes(array_values($this->operand), $value),
      ConditionOperator::Contains => $this->holds($value, $this->operand),
      ConditionOperator::Truthy => !in_array($value, [NULL, FALSE, '', []], TRUE),
    };
  }

  /**
   * {@inheritdoc}
   */
  public function fields(): array {
    return [$this->field];
  }

  /**
   * {@inheritdoc}
   */
  public function toArray(): array {
    if ($this->operator === ConditionOperator::Truthy) {
      return ['field' => $this->field];
    }

    return ['field' => $this->field, $this->operator->value => $this->operand];
  }

  /**
   * Loose scalar-aware equality.
   *
   * @param mixed $a
   *   The first value.
   * @param mixed $b
   *   The second value.
   *
   * @return bool
   *   TRUE when equal.
   */
  protected function equals(mixed $a, mixed $b): bool {
    if ($a === $b) {
      return TRUE;
    }

    return is_scalar($a) && is_scalar($b) && (string) $a === (string) $b;
  }

  /**
   * Whether the list holds a member equal to the value.
   *
   * @param list<mixed> $list
   *   The candidate list.
   * @param mixed $value
   *   The value.
   *
   * @return bool
   *   TRUE when the value is in the list.
   */
  protected function listIncludes(array $list, mixed $value): bool {
    foreach ($list as $item) {
      if ($this->equals($value, $item)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Whether an array value contains a member, or a string a substring.
   *
   * @param mixed $value
   *   The value (list or scalar).
   * @param mixed $needle
   *   The needle.
   *
   * @return bool
   *   TRUE when contained.
   */
  protected function holds(mixed $value, mixed $needle): bool {
    if (is_array($value)) {
      foreach ($value as $item) {
        if ($this->equals($item, $needle)) {
          return TRUE;
        }
      }

      return FALSE;
    }

    return is_scalar($value) && is_scalar($needle) && str_contains((string) $value, (string) $needle);
  }

}

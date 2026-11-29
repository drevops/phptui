<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Condition;

/**
 * How a leaf condition compares its field's value.
 *
 * The backing value is the key the condition serializes under.
 *
 * @internal
 *   Reached through the {@see Condition} factories, never stated directly.
 *
 * @package DrevOps\PhpTui\Condition
 */
enum ConditionOperator: string {

  // Matches when the field value equals the operand (scalar-aware).
  case Eq = 'eq';

  // Matches when the field value does not equal the operand.
  case Ne = 'ne';

  // Matches when the field value equals any member of the operand list.
  case In = 'in';

  // Matches when the field's list holds the operand, or its string holds it.
  case Contains = 'contains';

  // Matches when the field value is set and not empty.
  case Truthy = 'truthy';

}

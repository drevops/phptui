<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Schema;

use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Handler\Context;

/**
 * Resolves a field's answer-driven options for machine-readable output.
 *
 * A field whose options follow the answers has none until a resolver runs, so
 * an unresolved description of the form would advertise an empty list. The
 * options are settled against a caller-provided context - the answers known
 * so far, none for a plain schema - so the description carries the options
 * those answers allow.
 *
 * A resolver that throws for this context empties the list instead of failing
 * the description, as a closure default that cannot resolve becomes NULL.
 *
 * @package DrevOps\PhpTui\Schema
 */
final class OptionsResolver {

  /**
   * Resolve a field's options in place, if they follow the answers.
   *
   * Rows that a query of an earlier run left on the field are dropped, because
   * they belong to the answers of that run.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param \DrevOps\PhpTui\Handler\Context $context
   *   The context the resolver is called with.
   */
  public static function resolve(Field $field, Context $context): void {
    $field->forgetQuery();
    $resolver = $field->resolver();

    if (!$resolver instanceof \Closure) {
      return;
    }

    try {
      $field->settle($resolver($context));
    }
    catch (\Throwable) {
      // Settled options persist on the field across calls, so a set resolved
      // for an earlier context is still stored. Clear it, so the description
      // does not carry the options of another context.
      $field->settle([]);
    }
  }

}

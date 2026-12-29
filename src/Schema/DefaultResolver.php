<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Schema;

use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Handler\Context;

/**
 * Resolves a field's default for machine-readable output.
 *
 * A literal default is rendered without its disabled options (see
 * {@see Field::dropDisabled()}). For a closure default, a declared
 * representative default stands in for it, rendered as declared. Otherwise the
 * closure is evaluated against a caller-provided context carrying no prior
 * answers, so a form whose defaults are computed still advertises real values.
 * The evaluated value is rendered without its disabled options too. A closure
 * that cannot be resolved without answers - it throws when evaluated - resolves
 * to null.
 *
 * The output is plain text, so a password advertises only its declared
 * representative default.
 *
 * @package DrevOps\PhpTui\Schema
 */
final class DefaultResolver {

  /**
   * Resolve the default advertised for a field.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param \DrevOps\PhpTui\Handler\Context $context
   *   The context a closure default is evaluated against; its answers are the
   *   ones known so far - none, for a plain schema.
   *
   * @return mixed
   *   The literal default or the closure's evaluated value, either without its
   *   disabled options; the representative default as declared; or NULL when a
   *   closure cannot be resolved or the field is a password without a
   *   representative default.
   */
  public static function resolve(Field $field, Context $context): mixed {
    if ($field->type() === FieldType::Password) {
      return $field->schemaDefaultValue();
    }

    $default = $field->declaredValue();

    if (!$default instanceof \Closure) {
      return $field->dropDisabled($default);
    }

    if ($field->isSchemaDefault()) {
      return $field->schemaDefaultValue();
    }

    try {
      return $field->dropDisabled($default($context));
    }
    catch (\Throwable) {
      return NULL;
    }
  }

}

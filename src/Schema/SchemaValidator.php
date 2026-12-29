<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Schema;

use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Block\Tree;
use DrevOps\PhpTui\Handler\Context;
use DrevOps\PhpTui\Handler\HandlerRegistry;
use DrevOps\PhpTui\Screen\Collector;
use DrevOps\PhpTui\Screen\Source;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Translation\Translator;

/**
 * Validates an answer set against the configuration.
 *
 * Checks value types, limits, templates, validators, option membership and
 * required questions. Skips a question the answer set leaves off the form: its
 * own `when` condition is not met, or its section is absent. A question whose
 * options follow the answers is checked against the set the same answers
 * resolve to. A question whose options follow a query is looked up as a
 * collection looks it up, once nothing else in the set is refused.
 *
 * Returns a list of actionable error messages (empty when the set is valid).
 *
 * This class decides whether a payload is complete, because the rules resolve
 * only against an answer set. A question needs an answer only when the answers
 * put it on the form and it is required.
 *
 * The published schemas describe those rules but cannot resolve them, so their
 * requiredness never rejects a set this validator accepts.
 *
 * @package DrevOps\PhpTui\Schema
 */
class SchemaValidator {

  /**
   * Construct a validator.
   *
   * @param \DrevOps\PhpTui\Block\Panel $root
   *   The declared tree to validate against, read from the panel every declared
   *   panel hangs from.
   * @param \DrevOps\PhpTui\Handler\Context $context
   *   The run context an options resolver is evaluated against, its answers
   *   replaced by the set under validation; defaults to an empty context.
   * @param \DrevOps\PhpTui\Handler\HandlerRegistry $handlers
   *   The registry resolving a field id to the behaviour reused where the field
   *   declares none of its own; defaults to one that resolves nothing.
   */
  public function __construct(
    protected Panel $root,
    protected Context $context = new Context(),
    protected HandlerRegistry $handlers = new HandlerRegistry(),
  ) {
  }

  /**
   * Validate an answer set.
   *
   * @param array<string,mixed> $answers
   *   The answers keyed by question id.
   *
   * @return list<string>
   *   The validation errors; empty when valid.
   *
   * @throws \DrevOps\PhpTui\CollectException
   *   When a query source cannot answer.
   */
  public function validate(array $answers): array {
    $errors = [];
    $fields = Tree::fields($this->root);
    $answers = $this->normalize($fields, $answers);

    // $known holds every id in the tree, including display-only rows. A value
    // for a display-only id is ignored, not reported as an unknown question.
    $known = array_fill_keys(Tree::ids($this->root), TRUE);
    // Collection drops a value inside a section the payload hides before it
    // evaluates the conditions again. A single evaluation would require a
    // question that a run of the same payload never asks.
    $within = Tree::settled($this->root, $answers);
    // $asked excludes values from hidden sections and from blocks that collect
    // nothing, as collection does. Such a value in the resolver context would
    // allow options that collection refuses.
    $ids = array_fill_keys(array_map(static fn(Field $field): string => $field->id(), $fields), TRUE);
    $asked = array_intersect_key(Tree::held($this->root, $answers, $within), $ids);

    foreach ($fields as $field) {
      if (!($within[spl_object_id($field)] ?? TRUE)) {
        continue;
      }

      if (!array_key_exists($field->id(), $answers)) {
        if ($field->isRequired()) {
          $errors[] = Translator::t('Missing required question "@id".', ['@id' => $field->id()]);
        }

        continue;
      }

      // Options that follow the answers are settled against this answer set
      // before membership is checked. The run context carries the set, so a
      // resolver reads the same directory and update flag as in collection.
      OptionsResolver::resolve($field, new Context($this->context->directory, $asked, $this->context->isUpdate, $this->context->version));

      $loader = $field->loader();

      if ($loader instanceof \Closure) {
        Tree::prepare($this->root, $field);
        $field->settle($loader());
      }

      $error = $this->validateValue($field, $answers[$field->id()]);
      if ($error !== NULL) {
        $errors[] = $error;
      }
    }

    foreach (array_keys($answers) as $id) {
      if (!isset($known[(string) $id])) {
        $errors[] = Translator::t('Unknown question "@id".', ['@id' => Ansi::sanitize((string) $id)]);
      }
    }

    return $errors === [] ? $this->checkQueries($fields, $answers, $within) : $errors;
  }

  /**
   * Check the values that only a query can find.
   *
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields, in declaration order.
   * @param array<string,mixed> $answers
   *   The normalized answers keyed by question id.
   * @param array<int,bool> $within
   *   Which blocks are there, keyed by object id.
   *
   * @return list<string>
   *   The validation errors; empty when every value is found.
   *
   * @throws \DrevOps\PhpTui\CollectException
   *   When a query source cannot answer.
   */
  protected function checkQueries(array $fields, array $answers, array $within): array {
    $sources = [];
    $active = [];

    foreach ($fields as $field) {
      $is_answered = array_key_exists($field->id(), $answers);
      $sources[$field->id()] = $is_answered ? Source::Input : Source::Default;
      $active[$field->id()] = $is_answered && ($within[spl_object_id($field)] ?? TRUE);
    }

    $errors = [];

    try {
      foreach ((new Collector($this->handlers))->queryRefusals($fields, $answers, $sources, $active) as $id => $reason) {
        $errors[] = $this->optionMessage((string) $id, $reason);
      }
    }
    finally {
      // The tree is shared with collections, and the rows found here hold only
      // for these answers.
      foreach ($fields as $field) {
        $field->forgetQuery();
      }
    }

    return $errors;
  }

  /**
   * The answers as a collection holds them once each is normalized.
   *
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields, in declaration order.
   * @param array<string,mixed> $answers
   *   The answers keyed by question id.
   *
   * @return array<string,mixed>
   *   The answers, filtered, and transformed where their shape is right.
   */
  protected function normalize(array $fields, array $answers): array {
    foreach ($fields as $field) {
      $id = $field->id();

      if (!array_key_exists($id, $answers)) {
        continue;
      }

      $value = $field->normalizeValue(Ansi::sanitizeValue($answers[$id]));
      $transform = $field->transformer() ?? $this->handlers->transformer($id);

      // A transform expects the field's own type, and a value of any other is
      // reported as it stands.
      if ($transform instanceof \Closure && $field->acceptsValue($value)) {
        $value = Ansi::sanitizeValue($transform($value));
      }

      $answers[$id] = $field->normalizeValue($value);
    }

    return $answers;
  }

  /**
   * Validate a single value against its field.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param mixed $value
   *   The value.
   *
   * @return string|null
   *   The first error, or NULL when valid.
   */
  protected function validateValue(Field $field, mixed $value): ?string {
    // Emptiness is checked first, so a required field reports a missing value,
    // not NULL as a type error or an empty list as a count violation.
    $missing = $field->requiredViolation($value);
    if ($missing !== NULL) {
      return Translator::t('Question "@id": @error', ['@id' => $field->id(), '@error' => $missing]);
    }

    if (!$field->acceptsValue($value)) {
      return $this->constraintMessage($field, $field->valueType());
    }

    $bounds_error = $this->checkBounds($field, $value);
    if ($bounds_error !== NULL) {
      return $bounds_error;
    }

    $picker_error = $this->checkPicker($field, $value);
    if ($picker_error !== NULL) {
      return $picker_error;
    }

    $refusal = $field->templateViolation($value) ?? $field->validatorViolation($value, $this->handlers->validator($field->id()));
    if ($refusal !== NULL) {
      return Translator::t('Question "@id": @error', ['@id' => $field->id(), '@error' => $refusal]);
    }

    // The options of a queried field are known only after its query runs.
    return $field->fetcher() instanceof \Closure ? NULL : $this->checkOptions($field, $value);
  }

  /**
   * Check a value against the field's number, date or selection bounds.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param mixed $value
   *   The value.
   *
   * @return string|null
   *   An error, or NULL when in range (or when the field declares no bounds).
   */
  protected function checkBounds(Field $field, mixed $value): ?string {
    $violation = $field->boundsViolation($value);

    return $violation === NULL ? NULL : $this->constraintMessage($field, $violation);
  }

  /**
   * Check a value against the field's declared file picker constraints.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param mixed $value
   *   The value.
   *
   * @return string|null
   *   An error, or NULL when within limits (or the field declares no picker
   *   constraints).
   */
  protected function checkPicker(Field $field, mixed $value): ?string {
    $violation = $field->pickerViolation($value);

    return $violation === NULL ? NULL : $this->constraintMessage($field, $violation);
  }

  /**
   * Frame a constraint fragment as a question-scoped error message.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param string $constraint
   *   The constraint fragment (e.g. "a string", "between 1 and 10").
   *
   * @return string
   *   The framed message.
   */
  protected function constraintMessage(Field $field, string $constraint): string {
    return Translator::t('Question "@id" must be @constraint.', ['@id' => $field->id(), '@constraint' => $constraint]);
  }

  /**
   * Check option membership for choice fields.
   *
   * Rejects any supplied value that is not a selectable option, telling a
   * disabled option apart from an unknown one.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param mixed $value
   *   The value.
   *
   * @return string|null
   *   An error, or NULL when valid.
   */
  protected function checkOptions(Field $field, mixed $value): ?string {
    $error = $field->optionViolation($value);

    return $error === NULL ? NULL : $this->optionMessage($field->id(), $error);
  }

  /**
   * Frame an option fragment as a question-scoped error message.
   *
   * @param string $id
   *   The question id.
   * @param string $error
   *   The option fragment (e.g. 'value "pear" was not found').
   *
   * @return string
   *   The framed message.
   */
  protected function optionMessage(string $id, string $error): string {
    return Translator::t('Question "@id": @error.', ['@id' => $id, '@error' => $error]);
  }

}

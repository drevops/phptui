<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Schema;

use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\NumberBounds;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Block\SelectionBounds;
use DrevOps\PhpTui\Block\Template;
use DrevOps\PhpTui\Block\Tree;
use DrevOps\PhpTui\Condition\ConditionInterface;
use DrevOps\PhpTui\Handler\Context;
use DrevOps\PhpTui\Resolver\EnvNameResolver;
use DrevOps\PhpTui\Translation\Translator;

/**
 * Describes how to answer the form unattended as a JSON Schema.
 *
 * The schema (draft 2020-12) types the answers object keyed by question id.
 * Each property carries its allowed values (a `select`'s options, a number's
 * bounds), its `title`/`description`, whether it is `required` and its
 * `default`. The `env` variable that sets it is there too, with any further
 * names in `x-env-aliases`.
 *
 * A question the answers can take off the form carries the whole rule that
 * decides whether it is asked in `x-asked-when`. The rule combines the sections
 * holding the question with its own condition.
 *
 * `required` lists only the questions every run asks, because a validator
 * enforces it. A gated question listed there would reject a payload that
 * correctly omits a question the run never asks.
 *
 * A gated required question carries `x-required-when-asked` on its property,
 * beside the rule that gates it. Neither keyword rejects a payload the form
 * accepts.
 *
 * The rule is not composed into `if`/`then`, because 2 of its forms have no
 * single JSON Schema equivalent. A `contains` reads a list or a substring
 * depending on the answer, and a bare reference tests for a truthy value.
 *
 * {@see \DrevOps\PhpTui\Schema\SchemaValidator} composes the same rules
 * against a real answer set and is the authority on whether a payload is
 * complete.
 *
 * Only what the library controls appears here - the CLI flags an agent
 * ultimately calls are the consumer's to define, so they are absent. The
 * resolution order is the root `x-precedence`. A closure default is resolved
 * against the context (see {@see DefaultResolver}) rather than omitted.
 *
 * @package DrevOps\PhpTui\Schema
 */
class AgentHelp {

  /**
   * The variables that answer each field.
   */
  protected EnvNameResolver $names;

  /**
   * Construct the schema generator.
   *
   * @param \DrevOps\PhpTui\Block\Panel $root
   *   The declared tree to describe, read from the panel every declared panel
   *   hangs from.
   * @param \DrevOps\PhpTui\Handler\Context $context
   *   The context a closure default is evaluated against; defaults to an empty
   *   context carrying no prior answers.
   * @param string $envPrefix
   *   The prefix for per-question env variable names (e.g. "APP_"); under an
   *   empty prefix only a field naming its own variable carries the `env`
   *   annotation.
   */
  public function __construct(protected Panel $root, protected Context $context = new Context(), protected string $envPrefix = '') {
    $this->names = new EnvNameResolver($envPrefix);
  }

  /**
   * Generate the answer schema.
   *
   * @return string
   *   The JSON Schema, pretty-printed.
   */
  public function generate(): string {
    $properties = [];
    $required = [];

    $gates = Tree::gates($this->root);
    $gated = Tree::gated($this->root);

    foreach (Tree::fields($this->root) as $field) {
      // A pause is a gate rather than a question, so it carries no answer.
      if ($field->type() === FieldType::Pause) {
        continue;
      }

      $waits = $gated[spl_object_id($field)] ?? FALSE;
      $properties[$field->id()] = $this->property($field, $gates[spl_object_id($field)] ?? NULL, $waits);

      if ($field->isRequired() && !$waits) {
        $required[] = $field->id();
      }
    }

    $schema = [
      '$schema' => 'https://json-schema.org/draft/2020-12/schema',
      'type' => 'object',
      // Numeric ids that count up from 0 make the map a list, which has no keys
      // in JSON.
      'properties' => $properties === [] ? [] : (object) $properties,
    ];

    if ($required !== []) {
      $schema['required'] = $required;
    }

    $schema['x-precedence'] = ['provided', 'environment', 'discovered', 'derived', 'default'];

    return (string) json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
  }

  /**
   * Build the schema property for one field.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param \DrevOps\PhpTui\Condition\ConditionInterface|null $gate
   *   The rule deciding whether the question is asked at all, or NULL when
   *   nothing decides it or the rule cannot be read.
   * @param bool $gated
   *   Whether anything decides it, readable or not.
   *
   * @return array<string,mixed>
   *   The property definition.
   */
  protected function property(Field $field, ?ConditionInterface $gate, bool $gated): array {
    $values = $this->optionValues($field);
    $template = $field->template();
    $bounds = $field->numberBounds();
    $selections = $field->selectionBounds();
    $property = [];

    if ($field->isCollectingList()) {
      $property['type'] = 'array';
      $property['items'] = $values === [] ? ['type' => 'string'] : ['enum' => $values];
    }
    elseif ($field->type()->isCollectingInteger()) {
      $property['type'] = 'integer';
    }
    elseif ($field->type() === FieldType::Confirm) {
      $property['type'] = 'boolean';
    }
    else {
      $property['type'] = 'string';

      if ($values !== []) {
        $property['enum'] = $values;
      }
    }

    if ($field->type() === FieldType::Calendar) {
      $property['format'] = 'date';
    }

    // A template answer is the assembled string, so the property carries the
    // expression that string must match. No schema consumer reads the
    // pattern's own `{{slot}}` syntax.
    if ($template instanceof Template) {
      $property['pattern'] = $template->schemaPattern();
    }

    // The step is a keyboard increment and the library accepts any in-range
    // integer. A `multipleOf` would reject values the collection allows, so
    // the step is not published as one.
    if ($bounds instanceof NumberBounds) {
      if ($bounds->min !== NULL) {
        $property['minimum'] = $bounds->min;
      }
      if ($bounds->max !== NULL) {
        $property['maximum'] = $bounds->max;
      }
    }

    if ($selections instanceof SelectionBounds) {
      if ($selections->min !== NULL) {
        $property['minItems'] = $selections->min;
      }
      if ($selections->max !== NULL) {
        $property['maxItems'] = $selections->max;
      }
    }

    if ($field->labelText() !== '') {
      $property['title'] = Translator::t($field->labelText());
    }

    if ($field->descriptionText() !== '') {
      $property['description'] = Translator::t($field->descriptionText());
    }

    // Extension keywords: JSON Schema has no keyword for either, and
    // `description` would merge the 3 texts a form keeps separate. A
    // placeholder is not `examples` either: it shows the shape of an answer
    // without being a valid one.
    if ($field->helpText() !== '') {
      $property['x-help'] = Translator::t($field->helpText());
    }

    if ($field->placeholderText() !== '') {
      $property['x-placeholder'] = Translator::t($field->placeholderText());
    }

    // A section's rule covers the questions it holds, so the whole rule is
    // published. A question's own `when` omits the section that hides it.
    if ($gate instanceof ConditionInterface) {
      $property['x-asked-when'] = $gate->toArray();
    }

    // Set on the property: listing the question in the root `required` would
    // reject payloads the form accepts.
    if ($gated && $field->isRequired()) {
      $property['x-required-when-asked'] = TRUE;
    }

    $default = DefaultResolver::resolve($field, $this->context);
    if (!in_array($default, [NULL, '', []], TRUE)) {
      $property['default'] = $default;
    }

    if ($this->names->advertises($field)) {
      $property['env'] = $this->names->canonical($field);
    }

    // Independent of the canonical name: a declared alias is absolute, so it
    // answers the field even where the mechanical name is too bare to
    // advertise.
    $aliases = $this->names->aliases($field);
    if ($aliases !== []) {
      $property['x-env-aliases'] = $aliases;
    }

    return $property;
  }

  /**
   * The selectable option values of an option-constrained field.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   *
   * @return list<string>
   *   The values a supplied answer must be one of, or an empty list when the
   *   field is not constrained to a closed set.
   */
  protected function optionValues(Field $field): array {
    if (!$field->type()->isConstrainedToOptions()) {
      return [];
    }

    OptionsResolver::resolve($field, $this->context);

    return $field->selectableValues();
  }

}

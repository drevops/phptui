<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Resolver;

use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Translation\Translator;
use DrevOps\PhpTui\Utils\Paths;
use DrevOps\PhpTui\Utils\Strings;

/**
 * Assembles the non-interactive input map from the external answer layers.
 *
 * This overlay merges the external layers into 1 input map, so the TUI stays
 * dependency-free. Per-question environment variables are the lower layer and
 * a `--prompts` JSON string or file is the upper layer.
 *
 * That map is the top layer a collection resolves against, so the full
 * precedence is `--prompts` > env > discovered > derived > default.
 *
 * Environment values are strings, so they are coerced to the field's type.
 * `--prompts` values are already typed by JSON.
 *
 * {@see EnvNameResolver} names the variables that answer a field. A field may
 * replace its mechanical name and declare aliases beside it, and the first of
 * those names that is set answers it.
 *
 * @package DrevOps\PhpTui\Resolver
 */
class InputResolver {

  /**
   * Construct a resolver.
   *
   * @param string $envPrefix
   *   The prefix for per-question env variable names (e.g. "APP_").
   */
  public function __construct(protected string $envPrefix = '') {
  }

  /**
   * Build the input map for the given fields.
   *
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields to resolve inputs for.
   * @param string $prompts
   *   A `--prompts` JSON string, or a path to a JSON file, or empty.
   * @param array<string,string> $env
   *   The environment map (injected for testability).
   *
   * @return array<string,mixed>
   *   The input map keyed by field id.
   */
  public function resolve(array $fields, string $prompts, array $env): array {
    $names = new EnvNameResolver($this->envPrefix);
    $inputs = [];

    foreach ($fields as $field) {
      foreach ($names->all($field) as $name) {
        if (array_key_exists($name, $env)) {
          $inputs[$field->id()] = $this->coerce($env[$name], $field);

          break;
        }
      }
    }

    foreach ($this->parsePrompts($prompts) as $id => $value) {
      $inputs[$id] = $value;
    }

    return $inputs;
  }

  /**
   * Coerce a string environment value to the field's type.
   *
   * @param string $value
   *   The raw environment value.
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   *
   * @return mixed
   *   The coerced value.
   */
  protected function coerce(string $value, Field $field): mixed {
    $trimmed = trim($value);
    $truthy = ['1', 'true', 'yes', 'on'];

    return match (TRUE) {
      $field->type() === FieldType::Confirm, $field->type() === FieldType::Pause => in_array(Strings::lower($trimmed), $truthy, TRUE),
      $field->isCollectingList() => $this->splitList($value),
      // Only an integral value coerces. Any other value stays a string, so the
      // collection's type check rejects it instead of it silently becoming 0.
      $field->type()->isCollectingInteger() => $this->parseInteger($trimmed) ?? $value,
      default => $value,
    };
  }

  /**
   * Parse digits with an optional leading minus as an integer.
   *
   * @param string $text
   *   The text, without surrounding whitespace.
   *
   * @return int|null
   *   The integer, or NULL when the text names none that PHP can hold.
   */
  protected function parseInteger(string $text): ?int {
    if (!is_numeric($text) || preg_match('/^-?\d+$/', $text) !== 1) {
      return NULL;
    }

    // An integer cast changes digits outside the integer range, but arithmetic
    // converts them to a float.
    $number = $text + 0;

    return is_int($number) ? $number : NULL;
  }

  /**
   * Split a comma-separated string into a list of trimmed values.
   *
   * @param string $value
   *   The comma-separated value.
   *
   * @return list<string>
   *   The list of values.
   */
  protected function splitList(string $value): array {
    if (trim($value) === '') {
      return [];
    }

    return array_values(array_filter(array_map(trim(...), explode(',', $value)), static fn(string $item): bool => $item !== ''));
  }

  /**
   * Parse the `--prompts` operand (JSON string or file) into a map.
   *
   * @param string $prompts
   *   A JSON string, or a path to a JSON file, or empty.
   *
   * @return array<string,mixed>
   *   The decoded map keyed by field id.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the operand decodes to anything but a JSON object - failing loudly
   *   instead of silently discarding every supplied answer.
   */
  protected function parsePrompts(string $prompts): array {
    if ($prompts === '') {
      return [];
    }

    // Text opening like JSON is never read as a path, and a remote address or
    // network share is never opened, so a payload cannot name what is opened.
    $is_path = preg_match('/^\s*[{\[]/', $prompts) !== 1 && stream_is_local($prompts) && !Paths::reachesShare($prompts, '', $this->isWindows()) && is_file($prompts);
    $json = $is_path ? (string) file_get_contents($prompts) : $prompts;
    $data = json_decode($json, TRUE);

    // PHP encodes an empty map of answers as an empty list.
    if (!is_array($data) || ($data !== [] && str_starts_with(ltrim($json), '['))) {
      throw new FormException(Translator::t('The --prompts value is neither a JSON object nor a path to one.'));
    }

    $out = [];

    foreach ($data as $key => $value) {
      $out[(string) $key] = $value;
    }

    return $out;
  }

  /**
   * Whether the operand is opened on Windows.
   *
   * @return bool
   *   TRUE on Windows.
   */
  protected function isWindows(): bool {
    return DIRECTORY_SEPARATOR === '\\';
  }

}

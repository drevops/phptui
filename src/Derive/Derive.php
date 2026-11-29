<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Derive;

use DrevOps\PhpTui\Utils\Strings;

/**
 * A derive rule: a `{{field}}` template and an optional transform.
 *
 * Declared as `new Derive('{{name}}', Transform::Machine)` and owning its
 * computation.
 *
 * @package DrevOps\PhpTui\Derive
 */
final readonly class Derive {

  /**
   * Construct a derive rule.
   *
   * @param string $template
   *   The template with `{{field}}` tokens interpolated from current values.
   * @param \DrevOps\PhpTui\Derive\Transform|null $transform
   *   The transform normalizing the result, or NULL for none.
   */
  public function __construct(public string $template, public ?Transform $transform = NULL) {
  }

  /**
   * Compute the derived value from the current values.
   *
   * @param array<string,mixed> $values
   *   The current values keyed by field id.
   *
   * @return string
   *   The derived value.
   */
  public function compute(array $values): string {
    $interpolated = trim(Strings::interpolate($this->template, $values));

    return $this->transform instanceof Transform ? $this->transform->apply($interpolated) : $interpolated;
  }

  /**
   * The rule as the raw array shape used by the JSON schema.
   *
   * @return array<string,string>
   *   The raw rule.
   */
  public function toArray(): array {
    if (!$this->transform instanceof Transform) {
      return ['template' => $this->template];
    }

    return [
      'template' => $this->template,
      'transform' => $this->transform->value,
    ];
  }

}

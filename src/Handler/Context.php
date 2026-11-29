<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Handler;

/**
 * The run context passed to the handler hooks.
 *
 * @package DrevOps\PhpTui\Handler
 */
final readonly class Context {

  /**
   * Construct a context.
   *
   * @param string $directory
   *   The destination project directory.
   * @param array<string,mixed> $answers
   *   The collected answers, keyed by field id.
   * @param bool $isUpdate
   *   Whether the run targets an existing project (enables discovery).
   * @param string $version
   *   The version string used to stamp version placeholders.
   */
  public function __construct(
    public string $directory = '',
    public array $answers = [],
    public bool $isUpdate = FALSE,
    public string $version = '',
  ) {
  }

}

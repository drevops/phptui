<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Discovery;

/**
 * Discovers whether a path exists within the project directory.
 *
 * @package DrevOps\PhpTui\Discovery
 */
class PathExists extends AbstractDiscover {

  /**
   * Construct a path-exists discovery rule.
   *
   * @param string $path
   *   The path, relative to the project directory.
   */
  public function __construct(public readonly string $path) {
  }

  /**
   * {@inheritdoc}
   */
  public function discover(string $directory): mixed {
    $path = $this->locate($directory, $this->path);

    return $path !== NULL && file_exists($path);
  }

  /**
   * {@inheritdoc}
   */
  public function toArray(): array {
    return ['exists' => $this->path];
  }

}

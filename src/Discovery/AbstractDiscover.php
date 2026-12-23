<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Discovery;

use DrevOps\PhpTui\Utils\Paths;

/**
 * Base discovery rule with shared path handling.
 *
 * @package DrevOps\PhpTui\Discovery
 */
abstract class AbstractDiscover implements DiscoverInterface {

  /**
   * Find a path inside the project directory, once links are resolved.
   *
   * @param string $directory
   *   The project directory.
   * @param string $relative
   *   The path, relative to it.
   *
   * @return string|null
   *   The joined path, which need not exist, or NULL when it leads outside.
   */
  protected function locate(string $directory, string $relative): ?string {
    $path = $this->join($directory, $relative);

    return Paths::holds($directory, $path) ? $path : NULL;
  }

  /**
   * Join a directory and a relative path.
   *
   * @param string $directory
   *   The base directory.
   * @param string $relative
   *   The relative path.
   *
   * @return string
   *   The joined path.
   */
  protected function join(string $directory, string $relative): string {
    return rtrim($directory, '/') . '/' . ltrim($relative, '/');
  }

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Utils;

/**
 * Decides which paths a directory contains.
 *
 * @package DrevOps\PhpTui\Utils
 */
final class Paths {

  /**
   * Whether a directory holds a path, once links and `..` are resolved.
   *
   * @param string $directory
   *   The directory.
   * @param string $path
   *   The path; it need not exist.
   *
   * @return bool
   *   TRUE when the path is the directory or sits beneath it.
   */
  public static function holds(string $directory, string $path): bool {
    $path = self::withoutFileScheme($path);
    $floor = self::canonical(self::withoutFileScheme($directory));

    if ($floor === NULL) {
      return FALSE;
    }

    // PHP opens a path with its `..` parts removed by name, and other programs
    // follow links first, so both readings have to stay inside.
    foreach (array_unique([$path, self::named($path)]) as $reading) {
      $target = self::canonical($reading);

      if ($target === NULL || ($target !== $floor && !str_starts_with($target, rtrim($floor, '/') . '/'))) {
        return FALSE;
      }
    }

    return TRUE;
  }

  /**
   * The filesystem path a `file://` address names.
   *
   * @param string $path
   *   The path.
   *
   * @return string
   *   The path; unchanged when it is no such address.
   */
  protected static function withoutFileScheme(string $path): string {
    // On Windows, PHP drops the slashes in front of a drive letter.
    $start = DIRECTORY_SEPARATOR === '\\' ? '(?:/*(?=[a-z]:)|(?=/))' : '(?=/)';

    return (string) preg_replace('#^file://(?:localhost(?=/))?' . $start . '#i', '', $path);
  }

  /**
   * A path with its links and `..` parts resolved.
   *
   * The part that exists is resolved on the filesystem, and the rest by name.
   *
   * @param string $path
   *   The path.
   *
   * @return string|null
   *   The path, or NULL when what it names cannot be decided.
   */
  protected static function canonical(string $path): ?string {
    // PHP opens no path this long, and each part of it costs a lookup.
    if (strlen($path) >= PHP_MAXPATHLEN) {
      return NULL;
    }

    // PHP reads `data:` as a stream with no slashes after it.
    if ($path === '' || str_contains($path, "\0") || stripos($path, 'data:') === 0) {
      return NULL;
    }

    // Links resolve only on the plain filesystem.
    if (self::namesStream($path)) {
      [$scheme, $rest] = explode('://', $path, 2);

      return strtolower($scheme) . '://' . ltrim(self::collapse('/' . $rest), '/');
    }

    $missing = [];
    $existing = $path;
    $resolved = realpath($existing);

    while ($resolved === FALSE) {
      $parent = dirname($existing);

      // A link to nothing has no target to compare. A trailing slash makes
      // is_link() test the target instead of the link.
      if (is_link(rtrim($existing, '/' . DIRECTORY_SEPARATOR)) || $parent === $existing) {
        return NULL;
      }

      array_unshift($missing, basename($existing));
      $existing = $parent;
      $resolved = realpath($existing);
    }

    // Removing a `..` by name can expose a link that was not resolved.
    if (in_array('..', $missing, TRUE)) {
      return NULL;
    }

    return self::collapse(implode('/', [$resolved, ...$missing]));
  }

  /**
   * A path made absolute, with its `..` parts removed by name.
   *
   * @param string $path
   *   The path.
   *
   * @return string
   *   The path; unchanged when it holds no `..` or names a stream.
   */
  protected static function named(string $path): string {
    if (!str_contains($path, '..') || self::namesStream($path)) {
      return $path;
    }

    return self::collapse(self::root($path) !== '' ? $path : getcwd() . '/' . $path);
  }

  /**
   * The part of an absolute path that `..` cannot remove.
   *
   * @param string $path
   *   The path.
   *
   * @return string
   *   The root as it is written; empty for a relative path.
   */
  protected static function root(string $path): string {
    // A drive such as `C:/`, or a network share such as `//server/share/`.
    $pattern = DIRECTORY_SEPARATOR === '\\' ? '#^(?:[a-z]:[/\\\\]|[/\\\\]{2}[^/\\\\]+[/\\\\][^/\\\\]+[/\\\\]?|[/\\\\])#i' : '#^/#';

    return preg_match($pattern, $path, $matches) === 1 ? $matches[0] : '';
  }

  /**
   * Whether a path opens with a stream scheme, as in `vfs://`.
   *
   * @param string $path
   *   The path.
   *
   * @return bool
   *   TRUE when it does.
   */
  protected static function namesStream(string $path): bool {
    return preg_match('#^[a-z0-9+.\-]+://#i', $path) === 1;
  }

  /**
   * Resolve the `.` and `..` parts of an absolute path by name.
   *
   * @param string $path
   *   The path.
   *
   * @return string
   *   The path, separated by forward slashes.
   */
  protected static function collapse(string $path): string {
    $path = str_replace(DIRECTORY_SEPARATOR, '/', $path);
    $root = self::root($path);
    $parts = [];

    foreach (explode('/', substr($path, strlen($root))) as $part) {
      if ($part === '..') {
        array_pop($parts);
      }
      elseif ($part !== '' && $part !== '.') {
        $parts[] = $part;
      }
    }

    return ($root === '' ? '' : rtrim($root, '/') . '/') . implode('/', $parts);
  }

}

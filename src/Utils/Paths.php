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
   * How many links are followed before a path counts as leading nowhere.
   */
  protected const int LINK_LIMIT = 40;

  /**
   * Whether a directory holds a path, once links and `..` are resolved.
   *
   * @param string $directory
   *   The directory.
   * @param string $path
   *   The path; it need not exist.
   * @param bool $is_windows
   *   Whether Windows reads the paths.
   *
   * @return bool
   *   TRUE when the path is the directory or sits beneath it.
   */
  public static function holds(string $directory, string $path, bool $is_windows = DIRECTORY_SEPARATOR === '\\'): bool {
    // Resolving a path opens what it leads to, so its name is read first.
    if (self::reachesShare($path, $directory, $is_windows)) {
      return FALSE;
    }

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
   * Whether a path leads to a network share outside a trusted directory.
   *
   * Windows connects to the host of a share on the first file call that names
   * it. The path and the target of each link on it are therefore read by name,
   * and nothing they lead to is opened. A share that holds the trusted
   * directory or the working directory is allowed.
   *
   * @param string $path
   *   The path; it need not exist.
   * @param string $directory
   *   The trusted directory; empty trusts the working directory alone.
   * @param bool $is_windows
   *   Whether Windows reads the paths; no other system opens a share by name.
   *
   * @return bool
   *   TRUE when a file call on the path would reach another share.
   */
  public static function reachesShare(string $path, string $directory = '', bool $is_windows = DIRECTORY_SEPARATOR === '\\'): bool {
    // PHP opens no path this long.
    if (!$is_windows || strlen($path) >= PHP_MAXPATHLEN) {
      return FALSE;
    }

    $working = self::slashed((string) getcwd());
    $floor = rtrim(self::joined($working, self::slashed($directory)), '/');
    $trusted = array_map(self::share(...), [$working, $floor, self::slashed((string) realpath($floor))]);
    $path = self::joined($working, self::slashed($path));

    // PHP removes a `..` by name, and other programs follow links first.
    return self::strays($path, $floor, $trusted) || (str_contains($path, '..') && self::strays(self::collapse($path), $floor, $trusted));
  }

  /**
   * Whether a path or a link on it names a share that is not trusted.
   *
   * @param string $path
   *   The absolute path, separated by forward slashes.
   * @param string $floor
   *   The trusted directory, whose own links are not read.
   * @param list<string> $trusted
   *   The trusted shares.
   *
   * @return bool
   *   TRUE when it does, or when the links never end.
   */
  protected static function strays(string $path, string $floor, array $trusted): bool {
    for ($links = 0; $links <= self::LINK_LIMIT; $links++) {
      $share = self::share($path);

      if ($share !== '' && !in_array($share, $trusted, TRUE)) {
        return TRUE;
      }

      $target = self::redirected($path, $floor);

      if ($target === NULL) {
        return FALSE;
      }

      $path = $target;
    }

    return TRUE;
  }

  /**
   * A path with its first link replaced by what the link names.
   *
   * @param string $path
   *   The absolute path, separated by forward slashes.
   * @param string $floor
   *   The trusted directory, whose own links are not read.
   *
   * @return string|null
   *   The path, or NULL when no link is on it.
   */
  protected static function redirected(string $path, string $floor): ?string {
    $root = str_starts_with($path . '/', $floor . '/') ? $floor : self::anchor($path);
    $parts = explode('/', substr($path, strlen($root)));
    $walked = [];

    foreach ($parts as $index => $part) {
      if ($part === '' || $part === '.') {
        continue;
      }

      if ($part === '..') {
        array_pop($walked);

        continue;
      }

      $parent = rtrim($root, '/') . '/' . implode('/', $walked);
      $walked[] = $part;
      $link = rtrim($root, '/') . '/' . implode('/', $walked);

      if (is_link($link)) {
        $target = self::joined($parent, self::slashed((string) readlink($link)));

        return rtrim($target, '/') . '/' . implode('/', array_slice($parts, $index + 1));
      }
    }

    return NULL;
  }

  /**
   * A path without its stream schemes, separated by forward slashes.
   *
   * @param string $path
   *   The path.
   *
   * @return string
   *   The path.
   */
  protected static function slashed(string $path): string {
    // On Windows, PHP drops `localhost` from a file address, and the slashes in
    // front of a drive letter.
    $path = (string) preg_replace('#^((?:[a-z0-9+.\-]{2,}://)*file://)(?:localhost(?=[/\\\\]))?(?:[/\\\\]+(?=[a-z]:))?#i', '$1', $path);

    return str_replace('\\', '/', (string) preg_replace('#^(?:[a-z0-9+.\-]{2,}://)+#i', '', $path));
  }

  /**
   * A path made absolute against a directory.
   *
   * @param string $directory
   *   The absolute directory.
   * @param string $path
   *   The path, separated by forward slashes.
   *
   * @return string
   *   The path; unchanged when it is absolute.
   */
  protected static function joined(string $directory, string $path): string {
    return self::anchor($path) !== '' ? $path : rtrim($directory, '/') . '/' . $path;
  }

  /**
   * The drive, share or root an absolute Windows path starts at.
   *
   * @param string $path
   *   The path, separated by forward slashes.
   *
   * @return string
   *   The start of the path; empty for a relative one.
   */
  protected static function anchor(string $path): string {
    return preg_match('#^(?:[a-z]:/?|//[^/]*(?:/[^/]*)?|/)#i', $path, $matches) === 1 ? $matches[0] : '';
  }

  /**
   * The share or device a path names.
   *
   * @param string $path
   *   The path, separated by forward slashes.
   *
   * @return string
   *   The share as `//host/name` in lower case; empty for a local path.
   */
  protected static function share(string $path): string {
    // `/??/` opens the same namespace as `//?/`.
    $path = str_starts_with($path, '/??/') ? '//?/' . substr($path, 4) : $path;
    // `//?/UNC/host/name` and `//./UNC/host/name` open `//host/name`.
    $path = (string) preg_replace('#^//[?.]/UNC/+#i', '//', $path);

    return str_starts_with($path, '//') ? strtolower(self::anchor($path)) : '';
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

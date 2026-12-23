<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Translation\Translator;

/**
 * Optional type, extension and size limits on what a file picker may accept.
 *
 * Defines a valid pick: the mode (any entry, files or directories), the
 * extensions selectable files are limited to, and a maximum file size. The
 * predicate and the human phrase are defined only here, so the interactive
 * field, a headless collection and the answer-set validator all agree. The
 * class mirrors {@see NumberBounds} and {@see SelectionBounds}, and constrains
 * a filesystem path instead of a number or a count.
 *
 * @package DrevOps\PhpTui\Block
 */
final readonly class FilePickerConstraints {

  /**
   * The normalized allowed extensions (dot-less, lowercase); empty allows all.
   *
   * @var list<string>
   */
  public array $extensions;

  /**
   * Construct file picker constraints.
   *
   * @param \DrevOps\PhpTui\Block\FilePickerMode $mode
   *   Which entries may be selected (any, files or directories).
   * @param list<string> $extensions
   *   The extensions selectable files are limited to (dot-less,
   *   case-insensitive); empty allows every extension.
   * @param int|null $maxSize
   *   The inclusive maximum file size in bytes, or NULL for no size limit.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the maximum size is below 1 byte (a size limit below 1 byte can
   *   never be met; omit it instead).
   */
  public function __construct(
    public FilePickerMode $mode = FilePickerMode::Any,
    array $extensions = [],
    public ?int $maxSize = NULL,
  ) {
    if ($this->maxSize !== NULL && $this->maxSize < 1) {
      throw new FormException(Translator::t('File picker constraints declare a maximum size of @size below one byte.', [
        '@size' => $this->maxSize,
      ]));
    }

    $this->extensions = array_values(array_filter(array_map(
      static fn(string $extension): string => strtolower(ltrim($extension, '.')),
      $extensions,
    ), static fn(string $extension): bool => $extension !== ''));
  }

  /**
   * Whether nothing is constrained - any entry, any extension, any size.
   *
   * An unconstrained picker enforces nothing, so a supplied path is not
   * required to exist. Setting any 1 limit enforces the whole set, existence
   * included.
   *
   * @return bool
   *   TRUE when no limit is declared.
   */
  public function isUnconstrained(): bool {
    return $this->mode === FilePickerMode::Any && $this->extensions === [] && $this->maxSize === NULL;
  }

  /**
   * Whether an entry of the given kind may be selected under the mode.
   *
   * @param bool $is_dir
   *   Whether the entry is a directory.
   *
   * @return bool
   *   TRUE when an entry of that kind is selectable.
   */
  public function allowsType(bool $is_dir): bool {
    return match ($this->mode) {
      FilePickerMode::Any => TRUE,
      FilePickerMode::File => !$is_dir,
      FilePickerMode::Directory => $is_dir,
    };
  }

  /**
   * Whether a filename's extension is allowed.
   *
   * @param string $name
   *   The entry name or path.
   *
   * @return bool
   *   TRUE when the extension is allowed (or no extension limit applies).
   */
  public function allowsExtension(string $name): bool {
    if ($this->extensions === []) {
      return TRUE;
    }

    return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), $this->extensions, TRUE);
  }

  /**
   * The phrase for a path (or list of paths) that violates a limit, else NULL.
   *
   * Narrows the value to the paths it governs, then returns the phrase of the
   * first offending path. An empty value passes, because the required check
   * covers it.
   *
   * @param mixed $value
   *   The value to test - a path string, or a list of paths in multiple mode.
   *
   * @return string|null
   *   The phrase (e.g. "an existing file") when a path is invalid, else NULL.
   */
  public function violation(mixed $value): ?string {
    if ($this->isUnconstrained() || $value === '' || $value === []) {
      return NULL;
    }

    $paths = is_array($value) ? $value : [$value];

    foreach ($paths as $path) {
      // A non-string or empty entry is not an existing path, so it fails the
      // existence check instead of being skipped.
      $phrase = $this->pathViolation(is_string($path) ? $path : '');
      if ($phrase !== NULL) {
        return $phrase;
      }
    }

    return NULL;
  }

  /**
   * The first limit a single path violates, as a phrase, else NULL.
   *
   * @param string $path
   *   The path.
   *
   * @return string|null
   *   The violation phrase, or NULL when the path meets every limit.
   */
  protected function pathViolation(string $path): ?string {
    // A remote stream wrapper would answer the checks below over the network.
    if (!stream_is_local($path)) {
      return Translator::t('an existing path');
    }

    if ($this->mode === FilePickerMode::File && !is_file($path)) {
      return Translator::t('an existing file');
    }

    if ($this->mode === FilePickerMode::Directory && !is_dir($path)) {
      return Translator::t('an existing directory');
    }

    if ($this->mode === FilePickerMode::Any && !file_exists($path)) {
      return Translator::t('an existing path');
    }

    if ($this->extensions !== [] && is_file($path) && !$this->allowsExtension($path)) {
      return Translator::t('a file with a permitted extension (@extensions)', ['@extensions' => implode(', ', $this->extensions)]);
    }

    if ($this->maxSize !== NULL && is_file($path) && (int) filesize($path) > $this->maxSize) {
      return Translator::t('a file no larger than @size', ['@size' => self::formatBytes($this->maxSize)]);
    }

    return NULL;
  }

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

    $is_absolute = preg_match('#^(?:[/\\\\]|[a-z]:)#i', $path) === 1;

    return self::collapse($is_absolute ? $path : getcwd() . '/' . $path);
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
    $parts = [];

    foreach (explode('/', $path) as $part) {
      if ($part === '..') {
        array_pop($parts);
      }
      elseif ($part !== '' && $part !== '.') {
        $parts[] = $part;
      }
    }

    return (str_starts_with($path, '/') ? '/' : '') . implode('/', $parts);
  }

  /**
   * The human phrase for the active limits, e.g. "Files only. Max 2 MB.".
   *
   * @return string
   *   The phrase, or an empty string when nothing is constrained.
   */
  public function describe(): string {
    $parts = [];

    if ($this->mode === FilePickerMode::File) {
      $parts[] = Translator::t('Files only');
    }

    if ($this->mode === FilePickerMode::Directory) {
      $parts[] = Translator::t('Directories only');
    }

    if ($this->extensions !== []) {
      $parts[] = Translator::t('Extensions: @extensions', ['@extensions' => implode(', ', $this->extensions)]);
    }

    if ($this->maxSize !== NULL) {
      $parts[] = Translator::t('Max @size', ['@size' => self::formatBytes($this->maxSize)]);
    }

    return $parts === [] ? '' : implode('. ', $parts) . '.';
  }

  /**
   * Format a byte count as a compact human size, e.g. 2097152 as "2 MB".
   *
   * @param int $bytes
   *   The byte count.
   *
   * @return string
   *   The formatted size, scaled to the largest unit that keeps it above 1.
   */
  public static function formatBytes(int $bytes): string {
    $units = FileSizeUnit::cases();

    $value = (float) $bytes;
    $unit = 0;
    while ($value >= 1024.0 && $unit < count($units) - 1) {
      $value /= 1024.0;
      $unit++;
    }

    $rounded = round($value, 1);
    $formatted = $rounded === (float) (int) $rounded ? (string) (int) $rounded : (string) $rounded;

    return $formatted . ' ' . $units[$unit]->value;
  }

}

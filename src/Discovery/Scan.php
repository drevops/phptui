<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Discovery;

use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Utils\Paths;

/**
 * Discovers a list of directory entries, optionally filtered by type.
 *
 * A missing directory yields NULL: nothing is discovered, so the field keeps
 * its default. An existing empty directory yields an empty list, which is a
 * discovery of "no entries".
 *
 * @package DrevOps\PhpTui\Discovery
 */
class Scan extends AbstractDiscover {

  /**
   * Construct a scan discovery rule.
   *
   * @param string $dir
   *   The directory to scan, relative to the project directory.
   * @param \DrevOps\PhpTui\Discovery\ScanType $type
   *   The entry type to keep.
   */
  public function __construct(public readonly string $dir, public readonly ScanType $type = ScanType::Any) {
  }

  /**
   * {@inheritdoc}
   */
  public function discover(string $directory): mixed {
    $full = $this->locate($directory, $this->dir);

    if ($full === NULL || !is_dir($full)) {
      return NULL;
    }

    $entries = scandir($full);
    // @codeCoverageIgnoreStart
    if ($entries === FALSE) {
      return NULL;
    }
    // @codeCoverageIgnoreEnd
    $out = [];

    foreach ($entries as $entry) {
      if ($entry === '.') {
        continue;
      }

      if ($entry === '..') {
        continue;
      }

      // A detected value is sanitized, so a name holding control bytes would
      // come back naming a different entry.
      if (Ansi::sanitize($entry) !== $entry) {
        continue;
      }

      $path = $this->join($full, $entry);

      // Reading the type of an entry follows its link.
      if ($this->type !== ScanType::Any && !Paths::holds($directory, $path)) {
        continue;
      }

      if ($this->type === ScanType::Dir && !is_dir($path)) {
        continue;
      }
      if ($this->type === ScanType::File && !is_file($path)) {
        continue;
      }

      $out[] = $entry;
    }

    sort($out);

    return $out;
  }

  /**
   * {@inheritdoc}
   */
  public function toArray(): array {
    return ['scan' => ['dir' => $this->dir, 'type' => $this->type->value]];
  }

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Utils;

use DrevOps\PhpTui\Utils\Paths;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests which paths a directory contains.
 */
#[CoversClass(Paths::class)]
#[Group('utils')]
final class PathsTest extends TestCase {

  public function testLinkOutOfTheDirectoryIsFollowed(): void {
    $base = dirname(__DIR__, 4) . '/.artifacts/tmp/links-' . getmypid();

    try {
      mkdir($base . '/start', 0777, TRUE);
      mkdir($base . '/outside');

      if (!@symlink($base . '/outside', $base . '/start/out')) {
        $this->markTestSkipped('The platform creates no symbolic link.');
      }

      $paths = ['/start/out', '/start/out/new.csv', '/start/none/../out/new.csv', '/start/list.csv'];

      foreach ([$base, 'file:///' . ltrim($base, '/'), 'file://localhost/' . ltrim($base, '/')] as $root) {
        $held = array_map(static fn(string $path): bool => Paths::holds($root . '/start', $root . $path), $paths);

        $this->assertSame([FALSE, FALSE, FALSE, TRUE], $held);
      }
    }
    finally {
      if (is_link($base . '/start/out')) {
        unlink($base . '/start/out');
      }

      array_map(rmdir(...), array_filter([$base . '/start', $base . '/outside', $base], is_dir(...)));
    }
  }

  public function testRealPathIsResolvedBeforeItIsCompared(): void {
    $this->assertTrue(Paths::holds(__DIR__, __FILE__));
    $this->assertTrue(Paths::holds(__DIR__, __DIR__ . '/missing/crate.csv'));
    $this->assertTrue(Paths::holds('/', __FILE__));
    $this->assertFalse(Paths::holds(__DIR__, __DIR__ . '/../missing.csv'));
    $this->assertFalse(Paths::holds(__DIR__, __DIR__ . '/missing/../../crate.csv'));
    $this->assertFalse(Paths::holds(__DIR__, __DIR__ . '/missing/../crate.csv'));
    $this->assertFalse(Paths::holds(__DIR__, __DIR__ . '/x://../../../crate.csv'));
    $this->assertTrue(Paths::holds(__DIR__, __DIR__ . '/../Utils/' . basename(__FILE__)));
    $this->assertFalse(Paths::holds((string) getcwd(), 'data:text/plain,figs'));
    $this->assertFalse(Paths::holds((string) getcwd(), '../crate.csv'));
    $this->assertFalse(Paths::holds(__DIR__, __DIR__ . "/crate\0.csv"));
    $this->assertFalse(Paths::holds(__DIR__, ''));
    $this->assertFalse(Paths::holds(__DIR__, __DIR__ . str_repeat('/crate', PHP_MAXPATHLEN)));
  }

}

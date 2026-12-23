<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Functional;

use DrevOps\PhpTui\Utils\Paths;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\TestCase;

/**
 * Tests which paths a directory contains on the real filesystem.
 */
#[CoversClass(Paths::class)]
#[Group('utils')]
final class PathsTest extends TestCase {

  public function testLinkOutOfTheDirectoryIsFollowed(): void {
    $base = dirname(__DIR__, 3) . '/.artifacts/tmp/links-' . getmypid();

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
    $this->assertTrue(Paths::holds(__DIR__, __DIR__ . '/../Functional/' . basename(__FILE__)));
    $this->assertFalse(Paths::holds((string) getcwd(), 'data:text/plain,figs'));
    $this->assertFalse(Paths::holds((string) getcwd(), '../crate.csv'));
    $this->assertFalse(Paths::holds(__DIR__, __DIR__ . "/crate\0.csv"));
    $this->assertFalse(Paths::holds(__DIR__, ''));
    $this->assertFalse(Paths::holds(__DIR__, __DIR__ . str_repeat('/crate', PHP_MAXPATHLEN)));
  }

  /**
   * Tests that a `..` above a drive root stays on that drive.
   */
  #[RequiresOperatingSystemFamily('Windows')]
  public function testParentOfDriveRootIsTheDriveRoot(): void {
    $drive = substr(__DIR__, 0, 2);

    $this->assertTrue(Paths::holds(__DIR__, $drive . '/../..' . substr(__FILE__, 2)));
    $this->assertFalse(Paths::holds(__DIR__, $drive . '/../..' . substr(dirname(__DIR__), 2)));
  }

}

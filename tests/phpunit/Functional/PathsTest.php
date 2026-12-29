<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Functional;

use DrevOps\PhpTui\Block\FilePickerConstraints;
use DrevOps\PhpTui\Block\FilePickerMode;
use DrevOps\PhpTui\Field\FilePicker;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Resolver\InputResolver;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use DrevOps\PhpTui\Utils\Paths;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\TestCase;

/**
 * Tests which paths a directory contains on the real filesystem.
 */
#[CoversClass(FilePicker::class)]
#[CoversClass(FilePickerConstraints::class)]
#[CoversClass(InputResolver::class)]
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

  #[DataProvider('dataProviderReachesShare')]
  public function testReachesShare(string $path, string $directory, bool $expected): void {
    $this->assertSame($expected, Paths::reachesShare($path, $directory, TRUE));
    $this->assertFalse(Paths::reachesShare($path, $directory, FALSE));
  }

  public static function dataProviderReachesShare(): \Iterator {
    yield 'a relative path' => ['crates/figs.csv', '', FALSE];
    yield 'a drive' => ['C:\crates\figs.csv', '', FALSE];
    yield 'an address' => ['vfs://crates/figs.csv', '', FALSE];
    yield 'a share' => ['\\\\pallets\crates\figs.csv', '', TRUE];
    yield 'a share with forward slashes' => ['//pallets/crates/figs.csv', '', TRUE];
    yield 'a share by address' => ['file:////pallets/crates/figs.csv', '', TRUE];
    yield 'a share as a device' => ['\\\\?\UNC\pallets\crates\figs.csv', '', TRUE];
    yield 'a share as an object' => ['\??\UNC\pallets\crates\figs.csv', '', TRUE];
    yield 'the share of the directory' => ['\\\\PALLETS\crates\figs.csv', '//pallets/crates/fruit', FALSE];
    yield 'a neighbour of that share' => ['\\\\pallets\baskets\figs.csv', '//pallets/crates/fruit', TRUE];
    yield 'a share by local address' => ['file://localhost//pallets/crates/figs.csv', '', TRUE];
    yield 'a drive by address' => ['file:///C:/crates/figs.csv', '', FALSE];
    yield 'the share of a device directory' => ['\\\\pallets\crates\figs.csv', '//?/UNC/pallets/crates/fruit', FALSE];
    yield 'a device on that share' => ['\\\\.\UNC\pallets\crates\figs.csv', '//pallets/crates/fruit', FALSE];
    yield 'a device on another host' => ['\\\\?\UNC\baskets\crates\figs.csv', '//?/UNC/pallets/crates/fruit', TRUE];
  }

  /**
   * Tests that a file address reads the links of the drive path it names.
   */
  public function testLinkToShareIsFoundByFileAddress(): void {
    if (DIRECTORY_SEPARATOR === '\\') {
      $this->markTestSkipped('Windows creates no directory named like a drive.');
    }

    $base = dirname(__DIR__, 3) . '/.artifacts/tmp/drive-' . getmypid();
    $working = (string) getcwd();

    try {
      // A directory named like a drive stands in for one.
      mkdir($base . '/C:/shelf', 0777, TRUE);
      symlink('//pallets/crates', $base . '/C:/share');
      chdir($base);

      foreach (['', 'file://', 'file:///', 'file://localhost/', 'FILE://LOCALHOST/'] as $prefix) {
        $this->assertTrue(Paths::reachesShare($prefix . 'C:/share/figs.csv', '', TRUE), $prefix);
        $this->assertFalse(Paths::reachesShare($prefix . 'C:/shelf/figs.csv', '', TRUE), $prefix);
      }
    }
    finally {
      chdir($working);
      array_map(unlink(...), array_filter([$base . '/C:/share'], is_link(...)));
      array_map(rmdir(...), array_filter([$base . '/C:/shelf', $base . '/C:', $base], is_dir(...)));
    }
  }

  public function testLinkToShareIsNotFollowed(): void {
    $base = dirname(__DIR__, 3) . '/.artifacts/tmp/pallets-' . getmypid();
    $links = ['share' => '//pallets/crates', 'near' => 'share', 'loop' => 'loop', 'here' => 'shelf'];

    try {
      mkdir($base . '/shelf', 0777, TRUE);

      foreach ($links as $link => $target) {
        if (!@symlink($target, $base . '/' . $link)) {
          $this->markTestSkipped('The platform creates no symbolic link.');
        }
      }

      $paths = ['share', 'near/figs.csv', 'loop', 'shelf/../share', 'share/../shelf', 'here/figs.csv', 'shelf'];
      $reached = array_map(static fn(string $path): bool => Paths::reachesShare($base . '/' . $path, $base, TRUE), $paths);

      $this->assertSame([TRUE, TRUE, TRUE, TRUE, TRUE, FALSE, FALSE], $reached);
      $this->assertFalse(Paths::holds($base, $base . '/share/figs.csv', TRUE));
      $this->assertTrue(Paths::holds($base, $base . '/shelf', TRUE));
      $this->assertSame('an existing path', (new FilePickerConstraints(FilePickerMode::File))->violation($base . '/share', $base, TRUE));

      $picker = new class($base) extends FilePicker {

        /**
         * {@inheritdoc}
         */
        #[\Override]
        protected function isWindows(): bool {
          return TRUE;
        }

      };
      $drawn = $picker->view(new DefaultTheme(80, ThemeOptions::create()->with(ThemeOption::Color, FALSE)));

      $this->assertStringContainsString('shelf', $drawn);
      $this->assertStringNotContainsString('share', $drawn);
    }
    finally {
      array_map(unlink(...), array_filter(array_map(static fn(string $link): string => $base . '/' . $link, array_keys($links)), is_link(...)));
      array_map(rmdir(...), array_filter([$base . '/shelf', $base], is_dir(...)));
    }
  }

  public function testPromptsOnShareAreNotRead(): void {
    $base = dirname(__DIR__, 3) . '/.artifacts/tmp/prompts-share-' . getmypid();
    $resolver = new class() extends InputResolver {

      /**
       * {@inheritdoc}
       */
      #[\Override]
      protected function isWindows(): bool {
        return TRUE;
      }

    };

    try {
      mkdir($base, 0777, TRUE);
      file_put_contents($base . '/crate.json', '{"crate": "pear"}');
      $this->assertSame(['crate' => 'pear'], $resolver->resolve([], $base . '/crate.json', []));

      $this->expectException(FormException::class);

      // 2 leading slashes name a share there and the same file here.
      $resolver->resolve([], '/' . $base . '/crate.json', []);
    }
    finally {
      array_map(unlink(...), array_filter([$base . '/crate.json'], is_file(...)));
      array_map(rmdir(...), array_filter([$base], is_dir(...)));
    }
  }

  #[RequiresFunction('posix_mkfifo')]
  public function testPipeMeetsTheLimitsOfFiles(): void {
    $base = dirname(__DIR__, 3) . '/.artifacts/tmp/pipe-' . getmypid();

    try {
      mkdir($base, 0777, TRUE);
      posix_mkfifo($base . '/figs', 0600);

      $this->assertSame('a file with a permitted extension (csv)', (new FilePickerConstraints(extensions: ['csv']))->violation($base . '/figs'));
      $this->assertSame('a file no larger than 100 B', (new FilePickerConstraints(maxSize: 100))->violation($base . '/figs'));
    }
    finally {
      array_map(unlink(...), array_filter([$base . '/figs'], file_exists(...)));
      array_map(rmdir(...), array_filter([$base], is_dir(...)));
    }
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

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Functional;

use DrevOps\PhpTui\Field\FilePicker;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Theme\DefaultTheme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests a file picker that starts at the root of a real filesystem.
 */
#[CoversClass(FilePicker::class)]
#[Group('field')]
final class FilePickerRootTest extends TestCase {

  public function testDefaultBelowRootIsHighlighted(): void {
    $path = str_replace('\\', '/', __FILE__);
    $root = substr($path, 0, (int) strpos($path, '/') + 1);
    // A directory above this file can be hidden.
    $field = new FilePicker($root, $path, isShowingHidden: TRUE);

    $this->assertSame($path, $field->value());
    $this->assertSame(dirname($path), $this->crumb($field));

    // The highlight follows the path up, and stops at the root.
    for ($parent = dirname($path); strlen($parent) > strlen($root); $parent = str_replace('\\', '/', dirname($parent))) {
      $field->handle(Key::named(KeyName::Left));
      $this->assertSame($parent, $field->value());
    }

    $top = $field->value();
    $field->handle(Key::named(KeyName::Left));
    $this->assertSame($top, $field->value());
    $this->assertSame($root, $this->crumb($field));
  }

  #[DataProvider('dataProviderDefaultOutsideRootIsIgnored')]
  public function testDefaultOutsideRootIsIgnored(string $default): void {
    $this->assertSame('/', $this->crumb($this->windowsPicker('/', $default)));
  }

  public static function dataProviderDefaultOutsideRootIsIgnored(): \Iterator {
    yield 'a relative path' => ['crates/figs.csv'];
    yield 'a drive' => ['C:/crates/figs.csv'];
    yield 'a share' => ['//pallets/crates/figs.csv'];
    yield 'a share with mixed slashes' => ['/\pallets/crates/figs.csv'];

    $name = '/' . str_repeat('f', PHP_MAXPATHLEN);
    yield 'an overlong name on a share' => ['//pallets/crates' . $name];
    yield 'an overlong name on a share with mixed slashes' => ['/\pallets/crates' . $name];
    yield 'an overlong name on a share as an object' => ['/??/UNC/pallets/crates' . $name];
    yield 'an overlong directory on a share' => ['/\pallets/crates' . str_repeat('/figs', PHP_MAXPATHLEN)];
  }

  public function testDefaultBelowLinkToShareIsIgnored(): void {
    $base = str_replace('\\', '/', dirname(__DIR__, 3)) . '/.artifacts/tmp/picker-share-' . getmypid();

    try {
      mkdir($base . '/shelf', 0777, TRUE);
      touch($base . '/shelf/figs.csv');

      if (!@symlink('//pallets/crates', $base . '/share')) {
        $this->markTestSkipped('The platform creates no symbolic link.');
      }

      $this->assertSame(basename($base) . '/shelf', $this->crumb($this->windowsPicker($base, $base . '/shelf/figs.csv')));

      foreach (['/share/figs.csv', '/share/fruit/figs.csv', '/shelf/../share/figs.csv', '/share/' . str_repeat('f', PHP_MAXPATHLEN)] as $path) {
        $this->assertSame(basename($base), $this->crumb($this->windowsPicker($base, $base . $path)));
      }
    }
    finally {
      array_map(unlink(...), array_filter([$base . '/share'], is_link(...)));
      array_map(unlink(...), array_filter([$base . '/shelf/figs.csv'], is_file(...)));
      array_map(rmdir(...), array_filter([$base . '/shelf', $base], is_dir(...)));
    }
  }

  #[DataProvider('dataProviderMovingUpToShareReturnsToStart')]
  public function testMovingUpToShareReturnsToStart(string $start, string $default, int $presses, KeyName $key): void {
    $base = str_replace('\\', '/', dirname(__DIR__, 3)) . '/.artifacts/tmp/picker-up-' . getmypid();
    $links = ['/data/far' => $base . '/orchard', '/data/share' => '//pallets/crates', '/share-out' => '//pallets/crates'];

    try {
      mkdir($base . '/data/apples', 0777, TRUE);
      mkdir($base . '/orchard');
      touch($base . '/data/figs.csv');

      foreach ($links as $link => $target) {
        if (!@symlink($target, $base . $link)) {
          $this->markTestSkipped('The platform creates no symbolic link.');
        }
      }

      $start = $start === '/' ? $start : $base . $start;
      $default = $base . $default;
      $field = $this->windowsPicker($start, $default);
      $root = $start === '/' ? '/' : basename($start);
      $this->assertSame($root . substr(dirname($default), strlen($start)), $this->crumb($field));

      foreach (range(1, $presses) as $ignored) {
        $this->assertNotSame($root, $this->crumb($field));
        $field->handle(Key::named($key));
      }

      $this->assertSame($root, $this->crumb($field));

      // The first entry of the start directory is highlighted.
      $top = $field->value();
      $field->handle(Key::named(KeyName::Up));
      $this->assertSame($top, $field->value());

      if ($start !== '/') {
        $this->assertSame($start . '/apples', $top);
      }

      $field->handle(Key::named($key));
      $this->assertSame($root, $this->crumb($field));
      $this->assertSame($top, $field->value());
    }
    finally {
      array_map(unlink(...), array_filter(array_map(static fn(string $link): string => $base . $link, array_keys($links)), is_link(...)));
      array_map(unlink(...), array_filter([$base . '/data/figs.csv'], is_file(...)));
      array_map(rmdir(...), array_filter([$base . '/data/apples', $base . '/data', $base . '/orchard', $base], is_dir(...)));
    }
  }

  public static function dataProviderMovingUpToShareReturnsToStart(): \Iterator {
    foreach ([KeyName::Left, KeyName::Backspace] as $key) {
      yield $key->name . ' to a link beside the start' => ['/data', '/data/../share-out/../data/figs.csv', 2, $key];
      yield $key->name . ' to a link behind another link' => ['/data', '/data/far/../share/../figs.csv', 1, $key];
      yield $key->name . ' below the filesystem root' => ['/', '/data/far/../share/../figs.csv', 1, $key];
    }
  }

  #[DataProvider('dataProviderDriveRoot')]
  public function testDriveRoot(string $start): void {
    if (DIRECTORY_SEPARATOR === '\\') {
      $this->markTestSkipped('Windows creates no directory named like a drive.');
    }

    $base = dirname(__DIR__, 3) . '/.artifacts/tmp/drive-root-' . getmypid();
    $working = (string) getcwd();

    try {
      // A directory named like a drive stands in for one.
      mkdir($base . '/C:/crates', 0777, TRUE);
      mkdir($base . '/C:/shelf');
      touch($base . '/C:/shelf/figs.csv');
      touch($base . '/C:/shelf/pears.csv');
      chdir($base);

      $field = $this->windowsPicker($start, 'C:/shelf/pears.csv');
      $this->assertSame('C:/shelf/pears.csv', $field->value());
      $this->assertSame('C:/shelf', $this->crumb($field));

      $field->handle(Key::named(KeyName::Left));
      $field->handle(Key::named(KeyName::Left));
      $this->assertSame('C:/shelf', $field->value());
      // Windows reads a drive without its slash as the working directory there.
      $this->assertSame('C:/', $this->crumb($field));

      $this->assertSame('C:/', $this->crumb($this->windowsPicker($start, 'D:/shelf/pears.csv')));
    }
    finally {
      chdir($working);
      array_map(unlink(...), array_filter([$base . '/C:/shelf/figs.csv', $base . '/C:/shelf/pears.csv'], is_file(...)));
      array_map(rmdir(...), array_filter([$base . '/C:/shelf', $base . '/C:/crates', $base . '/C:', $base], is_dir(...)));
    }
  }

  public static function dataProviderDriveRoot(): \Iterator {
    yield 'a forward slash' => ['C:/'];
    yield 'a backslash' => ['C:\\'];
  }

  /**
   * A picker that reads its paths as Windows does.
   *
   * @param string $start
   *   The start directory.
   * @param string $default
   *   The default path.
   *
   * @return \DrevOps\PhpTui\Field\FilePicker
   *   The picker.
   */
  protected function windowsPicker(string $start, string $default): FilePicker {
    return new class($start, $default) extends FilePicker {

      /**
       * {@inheritdoc}
       */
      #[\Override]
      protected function isWindows(): bool {
        return TRUE;
      }

    };
  }

  /**
   * The breadcrumb a picker draws.
   *
   * @param \DrevOps\PhpTui\Field\FilePicker $field
   *   The picker.
   *
   * @return string
   *   The breadcrumb.
   */
  protected function crumb(FilePicker $field): string {
    return explode("\n", Ansi::strip($field->view(new DefaultTheme())))[0];
  }

}

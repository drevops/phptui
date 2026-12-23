<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Functional;

use DrevOps\PhpTui\Discovery\Dotenv;
use DrevOps\PhpTui\Discovery\JsonValue;
use DrevOps\PhpTui\Discovery\PathExists;
use DrevOps\PhpTui\Discovery\Scan;
use DrevOps\PhpTui\Discovery\ScanType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that discovery follows no link out of the project directory.
 */
#[CoversClass(Dotenv::class)]
#[CoversClass(JsonValue::class)]
#[CoversClass(PathExists::class)]
#[CoversClass(Scan::class)]
#[Group('discovery')]
final class DiscoveryLinksTest extends TestCase {

  public function testPathOutOfTheProjectIsNotDiscovered(): void {
    $base = dirname(__DIR__, 3) . '/.artifacts/tmp/discovery-' . getmypid();
    $project = $base . '/project';
    $outside = $base . '/outside';
    $links = [
      '.env' => $outside . '/.env',
      'crate.json' => $outside . '/crate.json',
      'crates' => $outside . '/crates',
      'baskets/plum' => $outside . '/crates',
      'baskets/plum.csv' => $outside . '/crate.json',
      'baskets/pear' => $project . '/shelf',
    ];

    try {
      array_map(static fn(string $dir): bool => mkdir($dir, 0777, TRUE), [$project . '/baskets', $project . '/shelf', $outside . '/crates/fig']);
      file_put_contents($outside . '/.env', "SEASON=winter\n");
      file_put_contents($outside . '/crate.json', '{"name": "Fig"}');

      foreach ($links as $link => $target) {
        if (!@symlink($target, $project . '/' . $link)) {
          $this->markTestSkipped('The platform creates no symbolic link.');
        }
      }

      $this->assertNull((new Dotenv('SEASON'))->discover($project));
      $this->assertNull((new JsonValue('crate.json', 'name'))->discover($project));
      $this->assertNull((new JsonValue('../outside/crate.json', 'name'))->discover($project));
      $this->assertFalse((new PathExists('crate.json'))->discover($project));
      $this->assertNull((new Scan('crates'))->discover($project));

      // A link that stays inside the project is followed.
      $this->assertTrue((new PathExists('baskets/pear'))->discover($project));
      $this->assertSame(['pear'], (new Scan('baskets', ScanType::Dir))->discover($project));
      $this->assertSame([], (new Scan('baskets', ScanType::File))->discover($project));
      $this->assertSame(['pear', 'plum', 'plum.csv'], (new Scan('baskets'))->discover($project));
    }
    finally {
      foreach (array_keys($links) as $link) {
        $path = $project . '/' . $link;

        // Windows removes a link to a directory with rmdir().
        if (is_link($path) && !@unlink($path)) {
          rmdir($path);
        }
      }

      array_map(unlink(...), array_filter([$outside . '/.env', $outside . '/crate.json'], is_file(...)));
      $dirs = [$project . '/baskets', $project . '/shelf', $project, $outside . '/crates/fig', $outside . '/crates', $outside, $base];
      array_map(rmdir(...), array_filter($dirs, is_dir(...)));
    }
  }

}

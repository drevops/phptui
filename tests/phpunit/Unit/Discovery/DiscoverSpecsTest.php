<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Discovery;

use DrevOps\PhpTui\Discovery\Dotenv;
use DrevOps\PhpTui\Discovery\JsonValue;
use DrevOps\PhpTui\Discovery\PathExists;
use DrevOps\PhpTui\Discovery\Scan;
use DrevOps\PhpTui\Discovery\ScanType;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the declarative discovery rule objects.
 */
#[CoversClass(Dotenv::class)]
#[CoversClass(JsonValue::class)]
#[CoversClass(PathExists::class)]
#[CoversClass(Scan::class)]
#[Group('discovery')]
final class DiscoverSpecsTest extends TestCase {

  /**
   * The virtual project directory.
   */
  protected string $dir;

  protected function setUp(): void {
    parent::setUp();
    vfsStream::setup('project', NULL, [
      '.env' => "# comment\n   \nNOEQUALS\nDRUPAL_PROFILE=standard\nSITE_NAME=\"Acme Site\"\nEMPTY=\n",
      'composer.json' => '{"name": "acme/site", "extra": {"drupal": {"webroot": "web"}}}',
      'web' => [
        'sites' => ['default' => ['settings.php' => '<?php']],
        'modules' => ['custom' => ['alpha' => ['alpha.info.yml' => ''], 'beta' => ['beta.info.yml' => '']]],
      ],
      'mixed' => [
        'afile.txt' => 'x',
        'adir' => ['keep' => ''],
      ],
    ]);
    $this->dir = vfsStream::url('project');
  }

  public function testDotenv(): void {
    $this->assertSame('standard', (new Dotenv('DRUPAL_PROFILE'))->discover($this->dir));
    $this->assertSame('Acme Site', (new Dotenv('SITE_NAME'))->discover($this->dir));
    $this->assertSame('', (new Dotenv('EMPTY'))->discover($this->dir));
    $this->assertNull((new Dotenv('MISSING'))->discover($this->dir));
  }

  public function testJsonValue(): void {
    $this->assertSame('acme/site', (new JsonValue('composer.json', 'name'))->discover($this->dir));
    $this->assertSame('web', (new JsonValue('composer.json', 'extra.drupal.webroot'))->discover($this->dir));
    $this->assertNull((new JsonValue('composer.json', 'nope.deep'))->discover($this->dir));
    $this->assertNull((new JsonValue('composer.json', 'extra'))->discover($this->dir));
    $this->assertNull((new JsonValue('missing.json', 'name'))->discover($this->dir));
    $this->assertNull((new JsonValue('', 'name'))->discover($this->dir));
    $this->assertNull((new JsonValue('composer.json', ''))->discover($this->dir));
  }

  public function testPathExists(): void {
    $this->assertTrue((new PathExists('web/sites/default/settings.php'))->discover($this->dir));
    $this->assertFalse((new PathExists('web/nope.php'))->discover($this->dir));
  }

  public function testScan(): void {
    $this->assertSame(['alpha', 'beta'], (new Scan('web/modules/custom', ScanType::Dir))->discover($this->dir));
    // A missing directory is "nothing to discover", not a detected empty list.
    $this->assertNull((new Scan('web/nope'))->discover($this->dir));
    // type=dir skips the file; type=file skips the directory.
    $this->assertSame(['adir'], (new Scan('mixed', ScanType::Dir))->discover($this->dir));
    $this->assertSame(['afile.txt'], (new Scan('mixed', ScanType::File))->discover($this->dir));
    $this->assertSame(['adir', 'afile.txt'], (new Scan('mixed'))->discover($this->dir));
    $this->assertSame(['adir'], (new Scan('mixed/', ScanType::Dir))->discover($this->dir));
    $this->assertSame(['afile.txt'], (new Scan('mixed/', ScanType::File))->discover($this->dir));
  }

  public function testCleanDirectoryDiscoversNothing(): void {
    vfsStream::setup('empty', structure: ['hollow' => []]);
    $dir = vfsStream::url('empty');

    $this->assertNull((new Dotenv('DRUPAL_PROFILE'))->discover($dir));
    $this->assertNull((new JsonValue('composer.json', 'name'))->discover($dir));
    $this->assertFalse((new PathExists('web'))->discover($dir));
    $this->assertNull((new Scan('web'))->discover($dir));

    // An existing directory with no entries is a real discovery: empty.
    $this->assertSame([], (new Scan('hollow'))->discover($dir));
  }

  public function testPathOutOfTheProjectIsNotDiscovered(): void {
    $base = dirname(__DIR__, 4) . '/.artifacts/tmp/discovery-' . getmypid();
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

  public function testToArray(): void {
    $this->assertSame(['dotenv' => 'TZ'], (new Dotenv('TZ'))->toArray());
    $this->assertSame(['json' => ['file' => 'composer.json', 'path' => 'name']], (new JsonValue('composer.json', 'name'))->toArray());
    $this->assertSame(['exists' => 'docker-compose.yml'], (new PathExists('docker-compose.yml'))->toArray());
    $this->assertSame(['scan' => ['dir' => 'modules', 'type' => 'dir']], (new Scan('modules', ScanType::Dir))->toArray());
  }

}

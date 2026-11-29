<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Derive;

use AlexSkrypnyk\Str2Name\Str2Name;
use DrevOps\PhpTui\Derive\Transform;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the value transforms.
 */
#[CoversClass(Transform::class)]
#[Group('derive')]
final class TransformTest extends TestCase {

  #[DataProvider('dataProviderApply')]
  public function testApply(Transform $transform, string $input, string $expected): void {
    $this->assertSame($expected, $transform->apply($input));
  }

  public static function dataProviderApply(): \Iterator {
    // A sample of the exposed str2name conversions - each transform's own
    // output is covered upstream, so this just checks apply() dispatches.
    yield 'machine' => [Transform::Machine, 'My Site! 2', 'my_site_2'];
    yield 'kebab' => [Transform::Kebab, 'My Site', 'my-site'];
    yield 'pascal' => [Transform::Pascal, 'my_site', 'MySite'];
    yield 'snake' => [Transform::Snake, 'My Site', 'my_site'];
    yield 'upper' => [Transform::Upper, 'plum', 'PLUM'];
  }

  #[DataProvider('dataProviderEveryCaseIsAConversion')]
  public function testEveryCaseIsAConversion(Transform $transform): void {
    $this->assertTrue(method_exists(Str2Name::class, $transform->value));
  }

  public static function dataProviderEveryCaseIsAConversion(): \Iterator {
    foreach (Transform::cases() as $transform) {
      yield $transform->name => [$transform];
    }
  }

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Playground;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Playground\FieldBehaviour\OrderCode;

/**
 * Tests the playground's 'order_code' handler class.
 */
#[CoversNothing]
#[Group('playground')]
final class OrderCodeTest extends TestCase {

  public static function setUpBeforeClass(): void {
    require_once __DIR__ . '/../../../../playground/handlers/OrderCode.php';
  }

  #[DataProvider('dataProviderValidate')]
  public function testValidate(mixed $value, bool $expected_valid): void {
    $error = OrderCode::validate($value);

    if ($expected_valid) {
      $this->assertNull($error);

      return;
    }

    $this->assertSame('An order code is exactly six letters or digits.', $error);
  }

  public static function dataProviderValidate(): \Iterator {
    yield 'letters and digits' => ['PEAR42', TRUE];
    yield 'lowercase' => ['apple1', TRUE];
    yield 'digits only' => ['123456', TRUE];
    yield 'trailing newline' => ["PEAR42\n", FALSE];
    yield 'trailing carriage return and newline' => ["PEAR42\r\n", FALSE];
    yield 'leading newline' => ["\nPEAR42", FALSE];
    yield 'too short' => ['PEAR4', FALSE];
    yield 'too long' => ['PEAR421', FALSE];
    yield 'punctuation' => ['PEAR-4', FALSE];
    yield 'empty' => ['', FALSE];
    yield 'non-string' => [123456, FALSE];
  }

  #[DataProvider('dataProviderTransform')]
  public function testTransform(mixed $value, mixed $expected): void {
    $this->assertSame($expected, OrderCode::transform($value));
  }

  public static function dataProviderTransform(): \Iterator {
    yield 'uppercase' => ['PEAR42', 'pear42'];
    yield 'already lowercase' => ['apple1', 'apple1'];
    yield 'non-string' => [123456, 123456];
  }

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit;

use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\CollectException;
use DrevOps\PhpTui\Resolver\InputResolver;
use DrevOps\PhpTui\Tests\Traits\IsolatesEnvTrait;
use DrevOps\PhpTui\Tui;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests an environment variable that answers a field holding an integer.
 */
#[CoversClass(InputResolver::class)]
#[Group('resolver')]
final class EnvIntegerTest extends TestCase {

  use IsolatesEnvTrait;

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $this->restoreEnv();

    parent::tearDown();
  }

  #[DataProvider('dataProviderIntegerIsAnswered')]
  public function testIntegerIsAnswered(FieldType $type, string $raw, int $expected): void {
    $this->assertSame(['ripeness' => $expected], $this->resolve($type, $raw));
    $this->assertSame($expected, $this->collect($type, $raw));
  }

  /**
   * Text naming an integer PHP can hold.
   *
   * @return \Iterator<string,array{\DrevOps\PhpTui\Block\FieldType,string,int}>
   *   The field type, the raw value and the expected answer, per case.
   */
  public static function dataProviderIntegerIsAnswered(): \Iterator {
    $zeros = str_repeat('0', 30);

    foreach ([FieldType::Number, FieldType::Rating] as $type) {
      yield $type->value . ', a digit' => [$type, '4', 4];
      yield $type->value . ', zero' => [$type, '0', 0];
      yield $type->value . ', negative' => [$type, '-4', -4];
      yield $type->value . ', negative zero' => [$type, '-0', 0];
      yield $type->value . ', leading zeros' => [$type, '007', 7];
      yield $type->value . ', negative with leading zeros' => [$type, '-007', -7];
      yield $type->value . ', only zeros' => [$type, $zeros, 0];
      yield $type->value . ', negative zeros' => [$type, '-' . $zeros, 0];
      yield $type->value . ', more leading zeros than an integer has digits' => [$type, $zeros . '7', 7];
      yield $type->value . ', surrounding whitespace' => [$type, " \t4\r\n", 4];
      yield $type->value . ', the largest integer' => [$type, (string) PHP_INT_MAX, PHP_INT_MAX];
      yield $type->value . ', the smallest integer' => [$type, (string) PHP_INT_MIN, PHP_INT_MIN];
      yield $type->value . ', the largest integer with leading zeros' => [$type, $zeros . PHP_INT_MAX, PHP_INT_MAX];
      yield $type->value . ', the smallest integer with leading zeros' => [$type, '-' . $zeros . substr((string) PHP_INT_MIN, 1), PHP_INT_MIN];
      yield $type->value . ', the largest integer in whitespace' => [$type, ' ' . PHP_INT_MAX . ' ', PHP_INT_MAX];
    }
  }

  #[DataProvider('dataProviderOtherTextIsRefused')]
  public function testOtherTextIsRefused(FieldType $type, string $raw): void {
    $this->assertSame(['ripeness' => $raw], $this->resolve($type, $raw));

    $this->expectException(CollectException::class);
    $this->expectExceptionMessage('Invalid value for field "ripeness": must be a whole number.');

    $this->collect($type, $raw);
  }

  /**
   * Text naming no integer PHP can hold.
   *
   * @return \Iterator<string,array{\DrevOps\PhpTui\Block\FieldType,string}>
   *   The field type and the raw value, per case.
   */
  public static function dataProviderOtherTextIsRefused(): \Iterator {
    // The largest integer ends in 7 and the smallest in 8 at every integer
    // size, so replacing the last digit steps 1 past the limit.
    $above = substr((string) PHP_INT_MAX, 0, -1) . '8';
    $below = substr((string) PHP_INT_MIN, 0, -1) . '9';

    foreach ([FieldType::Number, FieldType::Rating] as $type) {
      yield $type->value . ', 1 above the largest integer' => [$type, $above];
      yield $type->value . ', 1 below the smallest integer' => [$type, $below];
      yield $type->value . ', far above the largest integer' => [$type, PHP_INT_MAX . '0'];
      yield $type->value . ', far below the smallest integer' => [$type, PHP_INT_MIN . '0'];
      yield $type->value . ', more digits than a float can hold' => [$type, str_repeat('9', 400)];
      yield $type->value . ', above the largest integer with leading zeros' => [$type, '000' . $above];
      yield $type->value . ', above the largest integer in whitespace' => [$type, ' ' . $above . ' '];
      yield $type->value . ', a plus sign' => [$type, '+4'];
      yield $type->value . ', a fraction' => [$type, '4.0'];
      yield $type->value . ', an exponent' => [$type, '4e0'];
      yield $type->value . ', a lone minus sign' => [$type, '-'];
      yield $type->value . ', a word' => [$type, 'ripe'];
    }
  }

  /**
   * The input map for 1 variable, with the environment injected.
   *
   * @param \DrevOps\PhpTui\Block\FieldType $type
   *   The field type.
   * @param string $raw
   *   The raw value of the variable.
   *
   * @return array<string,mixed>
   *   The input map.
   */
  protected function resolve(FieldType $type, string $raw): array {
    return (new InputResolver('ORCHARD_'))->resolve([new Field('ripeness', 'Ripeness', $type)], '', ['ORCHARD_RIPENESS' => $raw]);
  }

  /**
   * The answer the facade collects from a real environment variable.
   *
   * @param \DrevOps\PhpTui\Block\FieldType $type
   *   The field type, a number or a rating on the widest scale.
   * @param string $raw
   *   The raw value of the variable.
   *
   * @return mixed
   *   The answer.
   */
  protected function collect(FieldType $type, string $raw): mixed {
    $this->putEnv('ORCHARD_RIPENESS', $raw);

    $form = Form::create('Orchard')->envPrefix('ORCHARD_')->panel('Delivery', 'delivery', static function (PanelBuilder $p) use ($type): void {
      $field = $type === FieldType::Rating ? $p->rating('Ripeness', 'ripeness') : $p->number('Ripeness', 'ripeness');
      $field->min(PHP_INT_MIN)->max(PHP_INT_MAX);
    });

    return (new Tui($form))->collect()->value('ripeness');
  }

}

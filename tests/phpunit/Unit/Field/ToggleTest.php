<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Field;

use DrevOps\PhpTui\Builder\FieldBuilder;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\Field\AbstractField;
use DrevOps\PhpTui\Field\Toggle;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Testing\ArrayKeyStream;
use DrevOps\PhpTui\Testing\FieldRunner;
use DrevOps\PhpTui\Testing\TuiTester;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the toggle field.
 */
#[CoversClass(Toggle::class)]
#[CoversClass(AbstractField::class)]
#[Group('field')]
final class ToggleTest extends TestCase {

  public function testDefaultAndFlip(): void {
    $field = new Toggle(['enabled' => 'Enabled', 'disabled' => 'Disabled'], 'enabled');
    $this->assertSame('enabled', $field->value());
    $this->assertStringContainsString('● Enabled', Ansi::strip($field->view(new DefaultTheme())));

    $field->handle(Key::named(KeyName::Space));
    $this->assertSame('disabled', $field->value());
    $this->assertStringContainsString('● Disabled', Ansi::strip($field->view(new DefaultTheme())));
  }

  public function testHonoursExplicitDefault(): void {
    $field = new Toggle(['enabled' => 'Enabled', 'disabled' => 'Disabled'], 'disabled');

    $this->assertSame('disabled', $field->value());
    $this->assertStringContainsString('● Disabled', Ansi::strip($field->view(new DefaultTheme())));
  }

  public function testUnknownDefaultFallsBackToFirst(): void {
    $field = new Toggle(['enabled' => 'Enabled', 'disabled' => 'Disabled'], 'nope');

    $this->assertSame('enabled', $field->value());
  }

  /**
   * Tests that numeric-string values stay strings in the field.
   *
   * @param string $default
   *   The declared default.
   * @param list<\DrevOps\PhpTui\Input\Key> $keys
   *   The keys pressed before accepting.
   * @param string $expected
   *   The expected answer.
   */
  #[DataProvider('dataProviderNumericStringValues')]
  public function testNumericStringValues(string $default, array $keys, string $expected): void {
    $options = ['1' => 'Small', '2' => 'Large'];
    $enter = Key::named(KeyName::Enter);

    $this->assertSame($expected, FieldRunner::run(new Toggle($options, $default), ArrayKeyStream::of(...[...$keys, $enter])));
  }

  /**
   * Tests that numeric-string values stay strings in a form.
   *
   * @param string $default
   *   The declared default.
   * @param list<\DrevOps\PhpTui\Input\Key> $keys
   *   The keys pressed before accepting.
   * @param string $expected
   *   The expected answer.
   */
  #[DataProvider('dataProviderNumericStringValues')]
  public function testNumericStringValuesInForm(string $default, array $keys, string $expected): void {
    $options = ['1' => 'Small', '2' => 'Large'];
    $enter = Key::named(KeyName::Enter);

    $form = Form::create('Orchard')
      ->panel('Basket', 'basket', fn(PanelBuilder $panel): FieldBuilder => $panel->toggle('Size', 'size')->options($options)->default($default));

    // Enter opens the panel, then the field.
    $answers = (new TuiTester($form))->rows(16)->run($enter, $enter, ...[...$keys, $enter]);

    $this->assertSame($expected, $answers->value('size'));
  }

  /**
   * Data provider for the numeric-string value tests.
   *
   * @return \Iterator<string, array{string, list<\DrevOps\PhpTui\Input\Key>, string}>
   *   The declared default, the keys pressed and the expected answer.
   */
  public static function dataProviderNumericStringValues(): \Iterator {
    yield 'first as default' => ['1', [], '1'];
    yield 'second as default' => ['2', [], '2'];
    yield 'flipped from first' => ['1', [Key::named(KeyName::Space)], '2'];
    yield 'flipped from second' => ['2', [Key::named(KeyName::Space)], '1'];
    yield 'first letter of label' => ['1', [Key::char('l')], '2'];
  }

  public function testNumericStringDefaultIsMarked(): void {
    $field = new Toggle(['1' => 'Small', '2' => 'Large'], '2');

    $this->assertStringContainsString('● Large', Ansi::strip($field->view(new DefaultTheme())));
  }

  #[DataProvider('dataProviderFlipKeys')]
  public function testFlipKeys(Key $key): void {
    $field = new Toggle(['enabled' => 'Enabled', 'disabled' => 'Disabled'], 'enabled');

    $field->handle($key);

    $this->assertSame('disabled', $field->value());
  }

  /**
   * Data provider for testFlipKeys().
   *
   * @return \Iterator<string, array{\DrevOps\PhpTui\Input\Key}>
   *   Each key that flips the switch.
   */
  public static function dataProviderFlipKeys(): \Iterator {
    yield 'space' => [Key::named(KeyName::Space)];
    yield 'left' => [Key::named(KeyName::Left)];
    yield 'right' => [Key::named(KeyName::Right)];
    yield 'up' => [Key::named(KeyName::Up)];
    yield 'down' => [Key::named(KeyName::Down)];
  }

  public function testDirectSelectionByFirstLetter(): void {
    $field = new Toggle(['enabled' => 'Enabled', 'disabled' => 'Disabled'], 'enabled');

    $field->handle(Key::char('d'));
    $this->assertSame('disabled', $field->value());

    $field->handle(Key::char('e'));
    $this->assertSame('enabled', $field->value());

    // Selection is case-insensitive.
    $field->handle(Key::char('D'));
    $this->assertSame('disabled', $field->value());

    // A letter matching neither label is a no-op.
    $field->handle(Key::char('z'));
    $this->assertSame('disabled', $field->value());
  }

  public function testFirstLetterCollisionSelectsFirstLabel(): void {
    $field = new Toggle(['public' => 'Public', 'private' => 'Private'], 'private');

    // Both labels start with "p"; the first-declared label wins.
    $field->handle(Key::char('p'));
    $this->assertSame('public', $field->value());

    // The colliding label stays reachable by flipping.
    $field->handle(Key::named(KeyName::Space));
    $this->assertSame('private', $field->value());
  }

  public function testAccept(): void {
    $field = new Toggle(['enabled' => 'Enabled', 'disabled' => 'Disabled'], 'enabled');

    $value = FieldRunner::run($field, ArrayKeyStream::of(Key::named(KeyName::Space), Key::named(KeyName::Enter)));

    $this->assertSame('disabled', $value);
    $this->assertTrue($field->isComplete());
  }

  public function testCancel(): void {
    $field = new Toggle(['enabled' => 'Enabled', 'disabled' => 'Disabled'], 'enabled');

    $field->handle(Key::named(KeyName::Escape));

    $this->assertTrue($field->isCancelled());
  }

  public function testAsciiRendering(): void {
    $field = new Toggle(['enabled' => 'Enabled', 'disabled' => 'Disabled'], 'enabled');
    $theme = new DefaultTheme(76, ThemeOptions::create()->with(ThemeOption::Unicode, FALSE)->with(ThemeOption::Color, FALSE));

    $view = $field->view($theme);

    $this->assertStringContainsString('(*) Enabled', $view);
    $this->assertStringContainsString('( ) Disabled', $view);
  }

  public function testFlipWithoutOptionsIsSafe(): void {
    $field = new Toggle([]);

    $field->handle(Key::named(KeyName::Space));

    $this->assertSame('', $field->value());
  }

  public function testHints(): void {
    $labels = array_map(static fn(Hint $hint): string => $hint->label, (new Toggle(['on' => 'On', 'off' => 'Off']))->hints());

    $this->assertSame(['toggle', 'accept', 'cancel'], $labels);
  }

}

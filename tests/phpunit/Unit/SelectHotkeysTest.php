<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit;

use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Builder\FieldBuilder;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\Field\Select;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Testing\TuiTester;
use DrevOps\PhpTui\Tui;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests option hotkeys through a whole form, on screen and headless.
 */
#[CoversClass(FieldBuilder::class)]
#[CoversClass(Field::class)]
#[CoversClass(Select::class)]
#[CoversClass(Tui::class)]
#[Group('tui')]
final class SelectHotkeysTest extends TestCase {

  public function testHotkeyAnswersTheFieldOnScreen(): void {
    // Open the panel and the fruit list, then press "c" to take Cherry
    // without arrowing.
    $answers = (new TuiTester($this->form()))->rows(16)->run($this->enter(), $this->enter(), Key::char('c'));

    $this->assertSame('cherry', $answers->value('fruit'));
  }

  public function testHotkeyTogglesInAMultipleSelectOnScreen(): void {
    $form = Form::create('Orchard')
      ->panel('Basket', 'basket', function (PanelBuilder $panel): void {
        $panel->select('Basket', 'basket')->multiple()->hotkeys()->options(['apple' => '[A]pple', 'carrot' => '[C]arrot', 'tomato' => '[T]omato']);
      });

    $answers = (new TuiTester($form))->rows(16)->run($this->enter(), $this->enter(), Key::char('t'), Key::char('a'), $this->enter());

    $this->assertSame(['apple', 'tomato'], $answers->value('basket'));
  }

  public function testHeadlessCollectionIgnoresHotkeys(): void {
    $answers = (new Tui($this->form()))->collect('{"fruit":"banana"}');

    $this->assertSame('banana', $answers->value('fruit'));
  }

  public function testLoadedOptionsDropAContestedHotkey(): void {
    // A loader runs mid-session, so 2 loaded rows claiming 1 key lose it
    // rather than failing the form.
    $form = Form::create('Orchard')
      ->panel('Fruit', 'fruit', function (PanelBuilder $panel): void {
        $panel->select('Fruit', 'fruit')->hotkeys()->options(static fn(): array => ['apple' => '[A]pple', 'apricot' => '[A]pricot', 'banana' => '[B]anana']);
      });

    $answers = (new TuiTester($form))->rows(16)->run($this->enter(), $this->enter(), Key::char('a'), Key::char('b'));

    $this->assertSame('banana', $answers->value('fruit'));
  }

  /**
   * The Enter key, as its own read.
   *
   * @return \DrevOps\PhpTui\Input\Key
   *   The key.
   */
  protected function enter(): Key {
    return Key::named(KeyName::Enter);
  }

  /**
   * A form with 1 hotkey select.
   *
   * @return \DrevOps\PhpTui\Builder\Form
   *   The form.
   */
  protected function form(): Form {
    return Form::create('Orchard')
      ->panel('Fruit', 'fruit', function (PanelBuilder $panel): void {
        $panel->select('Fruit', 'fruit')->hotkeys()->options(['apple' => '[A]pple', 'banana' => '[B]anana', 'cherry' => '[C]herry']);
      });
  }

}

<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Screen;

use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Input\KeyParser;
use DrevOps\PhpTui\InterruptException;
use DrevOps\PhpTui\Screen\ExternalEditor;
use DrevOps\PhpTui\Screen\Layout\PanelLayout;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Terminal\Terminal;
use DrevOps\PhpTui\Testing\KeyEncoder;
use DrevOps\PhpTui\Testing\ScreenTester;
use DrevOps\PhpTui\Theme\DefaultTheme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that pasted text is typed into an editor and does nothing else.
 */
#[CoversClass(ScreenController::class)]
#[CoversClass(Field::class)]
#[CoversClass(Key::class)]
#[CoversClass(KeyEncoder::class)]
#[Group('screen')]
final class PasteTest extends TestCase {

  /**
   * Tests that a paste lands in the open editor as text.
   *
   * @param \DrevOps\PhpTui\Block\FieldType $type
   *   The kind of field that is open.
   * @param string $pasted
   *   The pasted bytes.
   * @param \DrevOps\PhpTui\Input\KeyName $accept
   *   The key that accepts the field.
   * @param string $expected
   *   The answer.
   */
  #[DataProvider('dataProviderPasteIsTypedIntoTheOpenEditor')]
  public function testPasteIsTypedIntoTheOpenEditor(FieldType $type, string $pasted, KeyName $accept, string $expected): void {
    $tester = new ScreenTester($this->panel(new Field('note', 'Note', $type)));

    $answers = $tester->run(Key::named(KeyName::Enter), $this->paste($pasted), Key::named($accept));

    $this->assertSame($expected, $answers->value('note'));
  }

  /**
   * Data provider for testPasteIsTypedIntoTheOpenEditor().
   *
   * @return \Iterator<string,array{\DrevOps\PhpTui\Block\FieldType,string,\DrevOps\PhpTui\Input\KeyName,string}>
   *   The field type, the pasted bytes, the accepting key and the answer.
   */
  public static function dataProviderPasteIsTypedIntoTheOpenEditor(): \Iterator {
    yield 'a line break does not accept a text field' => [FieldType::Text, "Figs\nq", KeyName::Enter, 'Figs q'];
    yield 'a tab does not leave a text field' => [FieldType::Text, "Figs\tPlums", KeyName::Enter, 'Figs Plums'];
    yield 'a textarea keeps the lines' => [FieldType::Textarea, "Figs\r\nPlums\tand pears", KeyName::Tab, "Figs\nPlums\tand pears"];
    yield 'control bytes are dropped' => [FieldType::Textarea, "Figs\x05\033[2J", KeyName::Tab, 'Figs[2J'];
  }

  public function testPasteWithNoEditorOpenDoesNothing(): void {
    $field = (new Field('organic', 'Organic only?', FieldType::Confirm))->default(FALSE);
    $tester = new ScreenTester($this->panel($field, new Field('courier', 'Courier')));

    $answers = $tester->run($this->paste("\nyq\n"), Key::named(KeyName::Down), Key::named(KeyName::Enter), 'Coast', Key::named(KeyName::Enter));

    $this->assertFalse($answers->value('organic'));
    // The session outlived the "q" in the paste.
    $this->assertSame('Coast', $answers->value('courier'));
  }

  /**
   * Tests that a paste changes no answer that is picked.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param string $pasted
   *   The pasted bytes.
   * @param mixed $expected
   *   The answer.
   */
  #[DataProvider('dataProviderPasteAnswersNoChoice')]
  public function testPasteAnswersNoChoice(Field $field, string $pasted, mixed $expected): void {
    $tester = new ScreenTester($this->panel($field));

    $answers = $tester->run(Key::named(KeyName::Enter), $this->paste($pasted), Key::named(KeyName::Enter));

    $this->assertSame($expected, $answers->value('choice'));
  }

  /**
   * Data provider for testPasteAnswersNoChoice().
   *
   * @return \Iterator<string,array{\DrevOps\PhpTui\Block\Field,string,mixed}>
   *   The field, the pasted bytes and the answer.
   */
  public static function dataProviderPasteAnswersNoChoice(): \Iterator {
    yield 'a confirmation' => [(new Field('choice', 'Organic only?', FieldType::Confirm))->default(FALSE), "y\n", FALSE];
    yield 'a toggle' => [
      (new Field('choice', 'Slot', FieldType::Toggle))->options(['morning' => 'Morning', 'evening' => 'Evening'])->default('morning'),
      'evening e',
      'morning',
    ];
    yield 'a rating' => [(new Field('choice', 'Ripeness', FieldType::Rating))->min(1)->max(5)->default(2), '4', 2];
  }

  public function testPasteTogglesNoOptionByHotkey(): void {
    $field = (new Field('crates', 'Crates', FieldType::Select))->multiple()->options(['apple' => '[A]pple', 'pear' => '[P]ear'])->hotkeys()->default(['pear']);
    $tester = new ScreenTester($this->panel($field));

    $answers = $tester->run(Key::named(KeyName::Enter), $this->paste('ap'), Key::named(KeyName::Enter));

    $this->assertSame(['pear'], $answers->value('crates'));
  }

  /**
   * Tests that a number field takes the digits of a paste.
   *
   * @param string $pasted
   *   The pasted text.
   * @param int $expected
   *   The answer.
   */
  #[DataProvider('dataProviderPasteIntoNumberKeepsItsDigits')]
  public function testPasteIntoNumberKeepsItsDigits(string $pasted, int $expected): void {
    $tester = new ScreenTester($this->panel(new Field('crates', 'Crates', FieldType::Number)));

    $answers = $tester->run(Key::named(KeyName::Enter), $this->paste($pasted), Key::named(KeyName::Enter));

    $this->assertSame($expected, $answers->value('crates'));
  }

  /**
   * Data provider for testPasteIntoNumberKeepsItsDigits().
   *
   * @return \Iterator<string,array{string,int}>
   *   The pasted text and the answer.
   */
  public static function dataProviderPasteIntoNumberKeepsItsDigits(): \Iterator {
    yield 'digits' => ['1,200 crates', 1200];
    yield 'a leading minus' => [' -12', -12];
    yield 'a minus between digits' => ['1-2', 12];
  }

  public function testPasteInPartsIsQueriedOnce(): void {
    $queries = [];
    $field = (new Field('crate', 'Crate', FieldType::Search))->optionsFrom(static function (string $query) use (&$queries): array {
      $queries[] = $query;

      return ['plum' => 'Plum'];
    });
    $tester = new ScreenTester($this->panel($field));

    $tester->run(Key::named(KeyName::Enter), KeyParser::PASTE_START . 'pl', 'um ', 'crate' . KeyParser::PASTE_END, Key::named(KeyName::Escape));

    $this->assertSame(['', 'plum crate'], $queries);
  }

  public function testLongPasteIsTypedInOnePiece(): void {
    $text = str_repeat('figs and plums ', 20000);
    $started = hrtime(TRUE);
    $tester = new ScreenTester($this->panel(new Field('note', 'Note')));

    $answers = $tester->run(Key::named(KeyName::Enter), $this->paste($text . '!'), Key::named(KeyName::Enter));

    $this->assertSame($text . '!', $answers->value('note'));
    $this->assertLessThan(20, (hrtime(TRUE) - $started) / 1e9);
  }

  public function testPastedControlKeyDoesNotOpenTheExternalEditor(): void {
    $editor = new class() extends ExternalEditor {

      /**
       * The number of times the editor was opened.
       */
      public int $opened = 0;

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function command(): string {
        return 'true';
      }

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function edit(string $initial, ?Terminal $terminal = NULL): string {
        $this->opened++;

        return $initial;
      }

    };

    $field = (new Field('note', 'Note', FieldType::Textarea))->externalEditor();
    $tester = (new ScreenTester($this->panel($field)))->externalEditor($editor);
    $tester->run(Key::named(KeyName::Enter), $this->paste("\x05Figs"), Key::named(KeyName::Tab));

    $this->assertSame(0, $editor->opened);
    $this->assertSame('Figs', $field->value());
  }

  public function testInterruptEndsTheSessionInsideAnUnfinishedPaste(): void {
    $tester = new ScreenTester($this->panel(new Field('courier', 'Courier')));

    $this->expectException(InterruptException::class);

    $tester->run(Key::named(KeyName::Enter), KeyParser::PASTE_START . 'Figs', Key::named(KeyName::Interrupt));
  }

  /**
   * Tests that the unread input is dropped before the terminal is given back.
   *
   * @param string $bytes
   *   The bytes that end the session, before the ones left unread.
   */
  #[DataProvider('dataProviderSessionLeavesNothingForTheShell')]
  public function testSessionLeavesNothingForTheShell(string $bytes): void {
    $input = fopen('php://memory', 'r+');
    $output = fopen('php://memory', 'r+');
    $this->assertIsResource($input);
    $this->assertIsResource($output);
    fwrite($input, $bytes . str_repeat('figs ', 10) . "\ncrate\n");
    rewind($input);

    $terminal = new class($output, $input) extends Terminal {

      /**
       * The calls that matter to the shell, in order.
       *
       * @var list<string>
       */
      public array $calls = [];

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function discard(): void {
        $this->calls[] = 'discard';
      }

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function restore(): void {
        $this->calls[] = 'restore';
        parent::restore();
      }

    };

    $controller = new ScreenController($this->panel(new Field('courier', 'Courier')), new DefaultTheme());

    try {
      $controller->run($terminal);
    }
    catch (InterruptException) {
      // The session reports the interrupt after it restores the terminal.
    }

    $this->assertSame(['discard', 'restore'], array_slice($terminal->calls, 0, 2));
  }

  /**
   * Data provider for testSessionLeavesNothingForTheShell().
   *
   * @return \Iterator<string,array{string}>
   *   The bytes that end the session.
   */
  public static function dataProviderSessionLeavesNothingForTheShell(): \Iterator {
    yield 'an interrupt in a paste' => [KeyParser::PASTE_START . "\x03"];
    yield 'the quit key' => ['q'];
  }

  public function testPastedKeyMatchesNoTypedKeyAndSurvivesEncoding(): void {
    $pasted = Key::pasted('q');

    $this->assertFalse($pasted->equals(Key::char('q')));
    $this->assertTrue($pasted->isChar());
    $this->assertEquals([$pasted], (new KeyParser())->parse(KeyEncoder::encode($pasted)));
  }

  /**
   * A panel holding the given fields.
   *
   * @param \DrevOps\PhpTui\Block\Field ...$fields
   *   The fields.
   *
   * @return \DrevOps\PhpTui\Block\Panel
   *   The panel.
   */
  protected function panel(Field ...$fields): Panel {
    $panel = (new Panel('delivery', 'Delivery'))->layout(new PanelLayout());

    foreach ($fields as $field) {
      $panel->in(RegionName::Content)->add($field);
    }

    return $panel;
  }

  /**
   * The bytes a terminal delivers for pasted text.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The bytes.
   */
  protected function paste(string $text): string {
    return KeyParser::PASTE_START . $text . KeyParser::PASTE_END;
  }

}

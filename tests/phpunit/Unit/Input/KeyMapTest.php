<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Input;

use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Binding;
use DrevOps\PhpTui\Input\Command;
use DrevOps\PhpTui\Input\DefaultKeyMap;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyMap;
use DrevOps\PhpTui\Input\KeyMapManager;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Input\KeyParser;
use DrevOps\PhpTui\Input\Scope;
use DrevOps\PhpTui\Input\ScopedKeyMap;
use DrevOps\PhpTui\Input\ViewKeyMap;
use DrevOps\PhpTui\Input\VimKeyMap;
use DrevOps\PhpTui\Tests\Traits\ResetsRegistriesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the configurable key map: presets, scopes, resolution and validation.
 */
#[CoversClass(Action::class)]
#[CoversClass(Binding::class)]
#[CoversClass(Scope::class)]
#[CoversClass(ScopedKeyMap::class)]
#[CoversClass(KeyMap::class)]
#[CoversClass(DefaultKeyMap::class)]
#[CoversClass(VimKeyMap::class)]
#[CoversClass(ViewKeyMap::class)]
#[CoversClass(KeyMapManager::class)]
#[Group('input')]
final class KeyMapTest extends TestCase {

  use ResetsRegistriesTrait;

  protected function tearDown(): void {
    $this->restoreRegistries();
    parent::tearDown();
  }

  #[DataProvider('dataProviderDefaultBindings')]
  public function testDefaultBindings(Scope $scope, Key $key, Action $action, bool $expected): void {
    $map = KeyMapManager::create()->scope($scope);

    $this->assertSame($expected, $map->matches($key, $action));
  }

  public static function dataProviderDefaultBindings(): \Iterator {
    // Navigation.
    yield 'nav up moves up' => [Scope::navigation(), Key::named(KeyName::Up), Action::MoveUp, TRUE];
    yield 'nav enter activates' => [Scope::navigation(), Key::named(KeyName::Enter), Action::Activate, TRUE];
    yield 'nav enter is not accept' => [Scope::navigation(), Key::named(KeyName::Enter), Action::Accept, FALSE];
    yield 'nav q quits' => [Scope::navigation(), Key::char('q'), Action::Quit, TRUE];
    yield 'nav escape backs out' => [Scope::navigation(), Key::named(KeyName::Escape), Action::Back, TRUE];
    yield 'nav wheel scrolls' => [Scope::navigation(), Key::named(KeyName::MouseWheelDown), Action::ScrollDown, TRUE];
    yield 'nav ? opens help' => [Scope::navigation(), Key::char('?'), Action::Help, TRUE];
    // A bounded number steps with the arrows, which override base movement.
    yield 'number up increments' => [Scope::field(FieldType::Number), Key::named(KeyName::Up), Action::Increment, TRUE];
    yield 'number down decrements' => [Scope::field(FieldType::Number), Key::named(KeyName::Down), Action::Decrement, TRUE];
    yield 'number up is no longer move up' => [Scope::field(FieldType::Number), Key::named(KeyName::Up), Action::MoveUp, FALSE];
    yield 'number left still moves the caret' => [Scope::field(FieldType::Number), Key::named(KeyName::Left), Action::MoveLeft, TRUE];
    // A rating is walked along its scale, so both axes step it and neither
    // keeps its base movement meaning.
    yield 'rating right increments' => [Scope::field(FieldType::Rating), Key::named(KeyName::Right), Action::Increment, TRUE];
    yield 'rating up increments' => [Scope::field(FieldType::Rating), Key::named(KeyName::Up), Action::Increment, TRUE];
    yield 'rating left decrements' => [Scope::field(FieldType::Rating), Key::named(KeyName::Left), Action::Decrement, TRUE];
    yield 'rating down decrements' => [Scope::field(FieldType::Rating), Key::named(KeyName::Down), Action::Decrement, TRUE];
    yield 'rating right is no longer move right' => [Scope::field(FieldType::Rating), Key::named(KeyName::Right), Action::MoveRight, FALSE];
    yield 'rating enter accepts' => [Scope::field(FieldType::Rating), Key::named(KeyName::Enter), Action::Accept, TRUE];
    // Text.
    yield 'text enter accepts' => [Scope::field(FieldType::Text), Key::named(KeyName::Enter), Action::Accept, TRUE];
    yield 'text space inserts' => [Scope::field(FieldType::Text), Key::named(KeyName::Space), Action::InsertSpace, TRUE];
    yield 'text backspace deletes' => [Scope::field(FieldType::Text), Key::named(KeyName::Backspace), Action::DeleteBack, TRUE];
    yield 'text tab completes' => [Scope::field(FieldType::Text), Key::named(KeyName::Tab), Action::Complete, TRUE];
    // Suggest takes the same completion key while keeping the base movement
    // that arrows through its ranked list.
    yield 'suggest tab completes' => [Scope::field(FieldType::Suggest), Key::named(KeyName::Tab), Action::Complete, TRUE];
    yield 'suggest down still moves down' => [Scope::field(FieldType::Suggest), Key::named(KeyName::Down), Action::MoveDown, TRUE];
    // Template: Tab joins Down to step between slots, while Left and Right stay
    // on the base bindings so they move the caret inside the live slot.
    yield 'template tab steps forward' => [Scope::field(FieldType::Template), Key::named(KeyName::Tab), Action::MoveDown, TRUE];
    yield 'template down steps forward' => [Scope::field(FieldType::Template), Key::named(KeyName::Down), Action::MoveDown, TRUE];
    yield 'template up steps back' => [Scope::field(FieldType::Template), Key::named(KeyName::Up), Action::MoveUp, TRUE];
    yield 'template left still moves the caret' => [Scope::field(FieldType::Template), Key::named(KeyName::Left), Action::MoveLeft, TRUE];
    yield 'template enter accepts' => [Scope::field(FieldType::Template), Key::named(KeyName::Enter), Action::Accept, TRUE];
    // Textarea overrides the base.
    yield 'textarea enter is newline' => [Scope::field(FieldType::Textarea), Key::named(KeyName::Enter), Action::NewLine, TRUE];
    yield 'textarea enter is not accept' => [Scope::field(FieldType::Textarea), Key::named(KeyName::Enter), Action::Accept, FALSE];
    yield 'textarea tab accepts' => [Scope::field(FieldType::Textarea), Key::named(KeyName::Tab), Action::Accept, TRUE];
    // A control char is bindable in a text-entry scope; a printable one is not.
    yield 'textarea ctrl-e is external edit' => [Scope::field(FieldType::Textarea), Key::char("\x05"), Action::ExternalEdit, TRUE];
    // Password reveal toggle.
    yield 'password tab reveals' => [Scope::field(FieldType::Password), Key::named(KeyName::Tab), Action::Reveal, TRUE];
    // Confirm.
    yield 'confirm up toggles' => [Scope::field(FieldType::Confirm), Key::named(KeyName::Up), Action::Toggle, TRUE];
    yield 'confirm y is yes' => [Scope::field(FieldType::Confirm), Key::char('y'), Action::Yes, TRUE];
    yield 'confirm uppercase y is yes' => [Scope::field(FieldType::Confirm), Key::char('Y'), Action::Yes, TRUE];
    yield 'confirm enter accepts' => [Scope::field(FieldType::Confirm), Key::named(KeyName::Enter), Action::Accept, TRUE];
    // Toggle switch.
    yield 'toggle space flips' => [Scope::field(FieldType::Toggle), Key::named(KeyName::Space), Action::Toggle, TRUE];
    yield 'toggle enter accepts' => [Scope::field(FieldType::Toggle), Key::named(KeyName::Enter), Action::Accept, TRUE];
    // Multiple choice.
    yield 'multiselect space toggles' => [Scope::field(FieldType::Select, TRUE), Key::named(KeyName::Space), Action::Toggle, TRUE];
    yield 'multiselect right selects all' => [Scope::field(FieldType::Select, TRUE), Key::named(KeyName::Right), Action::SelectAll, TRUE];
    yield 'multiselect up moves up (inherited)' => [Scope::field(FieldType::Select, TRUE), Key::named(KeyName::Up), Action::MoveUp, TRUE];
    yield 'multisearch space toggles' => [Scope::field(FieldType::Search, TRUE), Key::named(KeyName::Space), Action::Toggle, TRUE];
    // File pickers reveal hidden entries on Tab; base arrows browse in and out.
    yield 'filepicker tab reveals' => [Scope::field(FieldType::FilePicker), Key::named(KeyName::Tab), Action::Reveal, TRUE];
    yield 'filepicker right browses in (inherited)' => [Scope::field(FieldType::FilePicker), Key::named(KeyName::Right), Action::MoveRight, TRUE];
    yield 'multifilepicker space toggles' => [Scope::field(FieldType::FilePicker, TRUE), Key::named(KeyName::Space), Action::Toggle, TRUE];
    yield 'multifilepicker tab reveals' => [Scope::field(FieldType::FilePicker, TRUE), Key::named(KeyName::Tab), Action::Reveal, TRUE];
    // Pause binds two keys to accept.
    yield 'pause enter accepts' => [Scope::field(FieldType::Pause), Key::named(KeyName::Enter), Action::Accept, TRUE];
    yield 'pause space accepts' => [Scope::field(FieldType::Pause), Key::named(KeyName::Space), Action::Accept, TRUE];
    // A scope with no overrides falls back to the base bindings.
    yield 'select falls back to base' => [Scope::field(FieldType::Select), Key::named(KeyName::Up), Action::MoveUp, TRUE];
  }

  public function testForFieldFallsBackToBaseInstance(): void {
    $map = KeyMapManager::create();

    // A single search filters by typed text, so it neither overrides a base
    // binding nor takes the help key: it is the very same base instance.
    $this->assertSame($map->scope(Scope::base()), $map->forField(FieldType::Search));
  }

  #[DataProvider('dataProviderVimPreset')]
  public function testVimPreset(Scope $scope, Key $key, Action $action, bool $expected): void {
    $map = KeyMapManager::create('vim')->scope($scope);

    $this->assertSame($expected, $map->matches($key, $action));
  }

  public static function dataProviderVimPreset(): \Iterator {
    yield 'nav j moves down' => [Scope::navigation(), Key::char('j'), Action::MoveDown, TRUE];
    yield 'nav k moves up' => [Scope::navigation(), Key::char('k'), Action::MoveUp, TRUE];
    yield 'nav h moves left' => [Scope::navigation(), Key::char('h'), Action::MoveLeft, TRUE];
    yield 'nav l moves right' => [Scope::navigation(), Key::char('l'), Action::MoveRight, TRUE];
    yield 'nav arrows still work' => [Scope::navigation(), Key::named(KeyName::Down), Action::MoveDown, TRUE];
    yield 'select j moves down' => [Scope::field(FieldType::Select), Key::char('j'), Action::MoveDown, TRUE];
    // A text field must keep j typeable, so it is not movement there.
    yield 'text j is not movement' => [Scope::field(FieldType::Text), Key::char('j'), Action::MoveDown, FALSE];
  }

  #[DataProvider('dataProviderViewPresetBindsNoKeyboardKey')]
  public function testViewPresetBindsNoKeyboardKey(Scope $scope, Key $key): void {
    $map = KeyMapManager::create('view')->scope($scope);

    foreach (Action::cases() as $action) {
      $this->assertFalse($map->matches($key, $action), $action->name);
    }
  }

  public static function dataProviderViewPresetBindsNoKeyboardKey(): \Iterator {
    $keys = [
      'up' => Key::named(KeyName::Up),
      'down' => Key::named(KeyName::Down),
      'left' => Key::named(KeyName::Left),
      'right' => Key::named(KeyName::Right),
      'enter' => Key::named(KeyName::Enter),
      'escape' => Key::named(KeyName::Escape),
      'space' => Key::named(KeyName::Space),
      'backspace' => Key::named(KeyName::Backspace),
      'tab' => Key::named(KeyName::Tab),
      'q' => Key::char('q'),
      '?' => Key::char('?'),
    ];

    $scopes = [
      'base' => Scope::base(),
      'navigation' => Scope::navigation(),
      'number' => Scope::field(FieldType::Number),
      'multiple select' => Scope::field(FieldType::Select, multiple: TRUE),
    ];

    foreach ($scopes as $scope_name => $scope) {
      foreach ($keys as $key_name => $key) {
        yield $scope_name . ' ' . $key_name => [$scope, $key];
      }
    }
  }

  public function testViewPresetKeepsTheWheel(): void {
    $map = KeyMapManager::create(ViewKeyMap::class)->navigation();

    $this->assertTrue($map->matches(Key::named(KeyName::MouseWheelUp), Action::ScrollUp));
    $this->assertTrue($map->matches(Key::named(KeyName::MouseWheelDown), Action::ScrollDown));
  }

  public function testViewPresetLeavesTheKeyboardToCommands(): void {
    $handler = static function (): void {};
    $commands = [
      new Command('refresh', $handler, KeyName::Enter, KeyName::Space),
      new Command('previous', $handler, KeyName::Up),
      new Command('next', $handler, KeyName::Down),
      new Command('close', $handler, KeyName::Escape, 'q'),
      new Command('explain', $handler, '?'),
    ];

    $map = KeyMapManager::create('view', $commands)->navigation();

    $this->assertSame($commands[0], $map->command(Key::named(KeyName::Enter)));
    $this->assertSame($commands[0], $map->command(Key::named(KeyName::Space)));
    $this->assertSame($commands[3], $map->command(Key::named(KeyName::Escape)));
    $this->assertSame($commands[1], $map->command(Key::named(KeyName::Up)));
    $this->assertSame($commands[2], $map->command(Key::named(KeyName::Down)));
    $this->assertSame($commands[3], $map->command(Key::char('q')));
    $this->assertSame($commands[4], $map->command(Key::char('?')));
  }

  public function testOverrideRetunesOneScope(): void {
    $map = KeyMapManager::create('default', [
      new Binding(Scope::field(FieldType::Select), Action::Accept, 'l', KeyName::Enter),
    ])->forField(FieldType::Select);

    $this->assertTrue($map->matches(Key::char('l'), Action::Accept));
    $this->assertTrue($map->matches(Key::named(KeyName::Enter), Action::Accept));
  }

  public function testMultipleSelectAcceptsPrintableBindings(): void {
    $map = KeyMapManager::create('default', [
      new Binding(Scope::field(FieldType::Select, multiple: TRUE), Action::SelectAll, 'a'),
      new Binding(Scope::field(FieldType::Select, multiple: TRUE), Action::SelectNone, 'n'),
    ])->forField(FieldType::Select, TRUE);

    $this->assertTrue($map->matches(Key::char('a'), Action::SelectAll));
    $this->assertTrue($map->matches(Key::char('n'), Action::SelectNone));
    $this->assertFalse($map->matches(Key::named(KeyName::Right), Action::SelectAll));
  }

  public function testScopeAccessorResolvesEachKind(): void {
    $map = KeyMapManager::create();

    $this->assertInstanceOf(ScopedKeyMap::class, $map->scope(Scope::base()));
    $this->assertSame($map->navigation(), $map->scope(Scope::navigation()));
    $this->assertSame($map->forField(FieldType::Textarea), $map->scope(Scope::field(FieldType::Textarea)));
  }

  public function testKeysForAndPrimaryAndUnbound(): void {
    $nav = KeyMapManager::create()->navigation();

    $this->assertTrue($nav->primary(Action::MoveUp)?->is(KeyName::Up));
    $this->assertCount(1, $nav->keysFor(Action::Quit));

    // Newline is not a navigation action.
    $this->assertNotInstanceOf(Key::class, $nav->primary(Action::NewLine));
    $this->assertSame([], $nav->keysFor(Action::NewLine));
    $this->assertFalse($nav->matches(Key::named(KeyName::Enter), Action::NewLine));
  }

  public function testActionForKey(): void {
    $nav = KeyMapManager::create()->navigation();

    $this->assertSame(Action::Quit, $nav->action(Key::char('q')));
    $this->assertSame(Action::Activate, $nav->action(Key::named(KeyName::Enter)));
    $this->assertNotInstanceOf(Action::class, $nav->action(Key::char('z')));
  }

  public function testNormalisesAllKeyForms(): void {
    $map = new KeyMap([
      new Binding(Scope::field(FieldType::Select), Action::Accept, Key::named(KeyName::Tab), KeyName::Enter, 'l'),
    ]);
    $select = $map->forField(FieldType::Select);

    $this->assertTrue($select->matches(Key::named(KeyName::Tab), Action::Accept));
    $this->assertTrue($select->matches(Key::named(KeyName::Enter), Action::Accept));
    $this->assertTrue($select->matches(Key::char('l'), Action::Accept));
  }

  public function testCharacterKeysTakeTheFormTheParserDelivers(): void {
    $map = new KeyMap([
      new Binding(Scope::field(FieldType::Select), Action::Accept, "\t", Key::char("\r")),
      new Binding(Scope::field(FieldType::Select), Action::Toggle, Key::char("\x05")),
    ]);
    $select = $map->forField(FieldType::Select);

    $this->assertTrue($select->matches(Key::named(KeyName::Tab), Action::Accept));
    $this->assertTrue($select->matches(Key::named(KeyName::Enter), Action::Accept));
    $this->assertTrue($select->matches(Key::char("\x05"), Action::Toggle));
  }

  #[DataProvider('dataProviderBindsSingleCharacter')]
  public function testBindsSingleCharacter(string $char): void {
    $typed = (new KeyParser())->parse($char);
    $this->assertCount(1, $typed);

    foreach ([$char, Key::char($char)] as $key) {
      $map = KeyMapManager::create('default', [new Binding(Scope::navigation(), Action::Quit, $key)])->navigation();

      $this->assertSame(Action::Quit, $map->action($typed[0]));
    }
  }

  /**
   * Characters that 1 key press delivers.
   *
   * @return \Iterator<string,array{string}>
   *   The character, per case.
   */
  public static function dataProviderBindsSingleCharacter(): \Iterator {
    yield '1 byte' => ['x'];
    yield '2 bytes' => ["\u{E9}"];
    yield '3 bytes' => ["\u{20AC}"];
    yield 'emoji of 4 bytes' => ["\u{1F34E}"];
    yield 'combining mark on its own' => ["\u{301}"];
    yield 'control character' => ["\x05"];
  }

  #[DataProvider('dataProviderRefusesOtherThanOneCharacter')]
  public function testRefusesOtherThanOneCharacter(string|Key $key): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('A character binding in the select scope must be a single character, got "' . ($key instanceof Key ? $key->char : $key) . '".');

    new KeyMap([new Binding(Scope::field(FieldType::Select), Action::Accept, $key)]);
  }

  /**
   * Text that no single key press delivers, as a string and as a key.
   *
   * @return \Iterator<string,array{string|\DrevOps\PhpTui\Input\Key}>
   *   The declared key, per case.
   */
  public static function dataProviderRefusesOtherThanOneCharacter(): \Iterator {
    $texts = [
      'empty' => '',
      '2 characters' => 'zx',
      '2 multi-byte characters' => "\u{E9}\u{E8}",
      'character and a line break' => "x\n",
      'letter with a combining mark' => "e\u{301}",
      'emoji of several code points' => "\u{1F468}\u{200D}\u{1F33E}",
      'escape sequence' => "\033[A",
      'invalid byte' => "\xFF",
      'truncated character' => "\xC3",
    ];

    foreach ($texts as $name => $text) {
      yield $name . ' as a string' => [$text];
      yield $name . ' as a key' => [Key::char($text)];
    }

    yield 'pasted text' => [Key::pasted('zx')];
  }

  #[DataProvider('dataProviderFailsLoudly')]
  public function testFailsLoudly(Binding $binding, string $message): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage($message);

    KeyMapManager::create('default', [$binding]);
  }

  public static function dataProviderFailsLoudly(): \Iterator {
    yield 'conflict in one scope' => [
      new Binding(Scope::navigation(), Action::Quit, KeyName::Enter),
      'bound to both Activate and Quit in the navigation scope',
    ];
    yield 'printable char in the base scope' => [
      new Binding(Scope::base(), Action::Accept, 'x'),
      'base scope may not bind the printable character',
    ];
    yield 'printable char in a text-entry scope' => [
      new Binding(Scope::field(FieldType::Search), Action::MoveDown, 'j'),
      'search scope consumes typed characters',
    ];
    // Claiming a digit in the rating scope would make that point un-typeable.
    yield 'digit in the rating scope' => [
      new Binding(Scope::field(FieldType::Rating), Action::Accept, '3'),
      'rating scope consumes typed characters',
    ];
    yield 'printable char in the multiple search scope' => [
      new Binding(Scope::field(FieldType::Search, multiple: TRUE), Action::SelectAll, 'a'),
      'search scope consumes typed characters',
    ];
    yield 'multi-byte char in the base scope' => [
      new Binding(Scope::base(), Action::Accept, "\u{E9}"),
      'base scope may not bind the printable character',
    ];
    yield 'multi-byte char in a text-entry scope' => [
      new Binding(Scope::field(FieldType::Search), Action::MoveDown, "\u{E9}"),
      'search scope consumes typed characters',
    ];
  }

  public function testUnknownPresetThrows(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Unknown key-map preset "nope"');

    KeyMapManager::create('nope');
  }

  public function testRegisterAndSelectByName(): void {
    $this->snapshotRegistry(KeyMapManager::class);
    KeyMapManager::register('registered-vim', VimKeyMap::class);

    $map = KeyMapManager::create('registered-vim')->navigation();

    $this->assertTrue($map->matches(Key::char('j'), Action::MoveDown));
  }

  public function testRegisterRejectsNonPreset(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('must extend');

    KeyMapManager::register('bad', \stdClass::class);
  }

  public function testCreateAcceptsPresetClassName(): void {
    $map = KeyMapManager::create(VimKeyMap::class)->navigation();

    $this->assertTrue($map->matches(Key::char('k'), Action::MoveUp));
  }

  public function testEmptyPresetNameIsDefault(): void {
    $map = KeyMapManager::create('')->forField(FieldType::Textarea);

    $this->assertTrue($map->matches(Key::named(KeyName::Enter), Action::NewLine));
  }

  #[DataProvider('dataProviderScope')]
  public function testScope(Scope $scope, string $token, string $label, bool $consumes_text, bool $filtering): void {
    $this->assertSame($token, $scope->token());
    $this->assertSame($label, $scope->labelText());
    $this->assertSame($consumes_text, $scope->isConsumingText());
    $this->assertSame($filtering, $scope->isFiltering());
  }

  public static function dataProviderScope(): \Iterator {
    yield 'base' => [Scope::base(), '@base', 'base', FALSE, FALSE];
    yield 'navigation' => [Scope::navigation(), '@navigation', 'navigation', FALSE, FALSE];
    yield 'text is a text-entry scope' => [Scope::field(FieldType::Text), 'field:Text', 'text', TRUE, FALSE];
    yield 'template is a text-entry scope' => [Scope::field(FieldType::Template), 'field:Template', 'template', TRUE, FALSE];
    yield 'select is not a text-entry scope' => [Scope::field(FieldType::Select), 'field:Select', 'select', FALSE, FALSE];
    // A rating selects a point by typed digit, so it reserves the digits.
    yield 'rating is a text-entry scope' => [Scope::field(FieldType::Rating), 'field:Rating', 'rating', TRUE, FALSE];
    // The file picker filters by typing, so it is a text-entry scope.
    yield 'filepicker is a text-entry scope' => [Scope::field(FieldType::FilePicker), 'field:FilePicker', 'filepicker', TRUE, FALSE];
    // A multiple select filters by typing, so it becomes a text-entry scope
    // with its own token, unlike the single select.
    yield 'multiple select is a distinct text-entry scope' => [Scope::field(FieldType::Select, TRUE), 'field:Select#multiple', 'select', TRUE, TRUE];
    yield 'multiple file picker keeps its own token' => [Scope::field(FieldType::FilePicker, TRUE), 'field:FilePicker#multiple', 'filepicker', TRUE, FALSE];
    // A multiple search keeps its query, which may drive a backend source.
    yield 'multiple search is not a filtering scope' => [Scope::field(FieldType::Search, TRUE), 'field:Search#multiple', 'search', TRUE, FALSE];
  }

  public function testBindingHoldsItsDeclaration(): void {
    $binding = new Binding(Scope::navigation(), Action::Quit, KeyName::Escape, 'x');

    $this->assertTrue($binding->scope->isNavigation);
    $this->assertSame(Action::Quit, $binding->action);
    $this->assertSame([KeyName::Escape, 'x'], $binding->keys);
  }

}

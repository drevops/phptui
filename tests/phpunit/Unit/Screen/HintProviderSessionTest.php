<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Screen;

use DrevOps\PhpTui\Block\Legend;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Command;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyMapManager;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Input\ScopedKeyMap;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Testing\ScreenTester;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests a caller's hint provider choosing what the footer advertises.
 */
#[CoversClass(ScreenController::class)]
#[CoversClass(ScreenTester::class)]
#[CoversClass(Legend::class)]
#[CoversClass(Hint::class)]
#[CoversClass(ScopedKeyMap::class)]
#[Group('screen')]
final class HintProviderSessionTest extends TestCase {

  public function testProviderReplacesTheDefaultHints(): void {
    $details = new Command('show details', static function (): void {}, 'd');
    $tester = $this->tester($details)->hints(static fn(array $hints): array => [new Hint('show details', $details), new Hint('quit', Action::Quit)]);

    $tester->run();

    $this->assertStringContainsString('D to show details · Q to quit', $tester->frame());
    $this->assertStringNotContainsString('to move', $tester->frame());
  }

  public function testCommandHintShowsTheCommandLabel(): void {
    $previous = new Command('pick a crate', static function (): void {}, 'k');
    $next = new Command('next crate', static function (): void {}, 'j');
    $details = new Command('show details', static function (): void {}, 'd');
    $tester = $this->tester($previous, $next, $details)->hints(static fn(array $hints): array => [Hint::for($details), Hint::for($previous, $next)]);

    $tester->run();

    $this->assertStringContainsString('D to show details · K/J to pick a crate', $tester->frame());
    $this->assertStringNotContainsString('to next crate', $tester->frame());
  }

  public function testProviderIsGivenTheDefaultHints(): void {
    $seen = [];
    $tester = $this->tester()->hints(static function (array $hints) use (&$seen): array {
      $seen = array_map(static fn(Hint $hint): string => $hint->label, $hints);

      return array_values(array_filter($hints, static fn(Hint $hint): bool => $hint->label !== 'go back'));
    });

    // Entering the panel puts the cursor on a field with help.
    $tester->run(Key::named(KeyName::Enter));

    $this->assertSame(['move', 'select', 'go back', 'quit', 'show help'], $seen);
    $this->assertStringContainsString('↑/↓ to move · ↵ to select · Q to quit · ? to show help', $tester->frame());
    $this->assertStringNotContainsString('to go back', $tester->frame());
  }

  public function testProviderSwapsHintsAsTheScreenChanges(): void {
    $view = 'live';
    $details = new Command('show details', static function () use (&$view): void {
      $view = 'details';
    }, 'd');
    $tester = $this->tester($details)->hints(static function () use (&$view, $details): array {
      return $view === 'live'
        ? [new Hint('show details', $details)]
        : [new Hint('return', Action::Back)];
    });

    $tester->run('d');

    $this->assertStringContainsString('D to show details', $tester->frame(0));
    $this->assertStringNotContainsString('to return', $tester->frame(0));
    $this->assertStringContainsString('ESC to return', $tester->frame());
    $this->assertStringNotContainsString('to show details', $tester->frame());
  }

  public function testCommandHintIsDroppedWhileFieldIsOpen(): void {
    $save = new Command('save', static function (): void {}, 's');
    $tester = $this->tester($save)->hints(static fn(array $hints): array => [new Hint('save', $save), ...$hints]);

    $tester->run(Key::named(KeyName::Enter), Key::named(KeyName::Enter));

    $this->assertStringContainsString('S to save · ↑/↓ to move', $tester->frame(0));
    $this->assertStringNotContainsString('to save', $tester->frame());
  }

  public function testProviderNeverRunsWithTheFooterOff(): void {
    $calls = 0;
    $tester = $this->tester()->footer(FALSE)->hints(static function (array $hints) use (&$calls): array {
      $calls++;

      return $hints;
    });

    $tester->run(Key::named(KeyName::Enter));

    $this->assertSame(0, $calls);
    $this->assertStringNotContainsString('to quit', $tester->frame());
  }

  #[DataProvider('dataProviderInvalidProviderReturnThrows')]
  public function testInvalidProviderReturnThrows(mixed $returned, string $message): void {
    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage($message);

    (new \ReflectionMethod(ScreenController::class, 'validHints'))->invoke(NULL, $returned);
  }

  public function testValidProviderReturnIsKept(): void {
    $hints = [new Hint('quit', Action::Quit)];

    $this->assertSame($hints, (new \ReflectionMethod(ScreenController::class, 'validHints'))->invoke(NULL, $hints));
  }

  /**
   * Data provider for testInvalidProviderReturnThrows().
   *
   * @return \Iterator<string, array{mixed, string}>
   *   The value the provider returns, and part of the message it throws.
   */
  public static function dataProviderInvalidProviderReturnThrows(): \Iterator {
    yield 'not an array' => ['quit', 'got string'];
    yield 'keyed array' => [['quit' => new Hint('quit', Action::Quit)], 'got array'];
    yield 'holding a non-hint' => [[new Hint('quit', Action::Quit), 'save'], 'got a list holding string'];
  }

  /**
   * A tester for a form with one text field, answering to some commands.
   */
  protected function tester(Command ...$commands): ScreenTester {
    return (new ScreenTester($this->order()))->columns(120)->rows(16)->keys(KeyMapManager::create('default', array_values($commands)));
  }

  /**
   * An order form whose one panel holds a text field with help.
   */
  protected function order(): Panel {
    return Form::create('Order')
      ->panel('Produce order', 'order', static function (PanelBuilder $p): void {
        $p->text('Order name', 'name')->default('Weekly')->help('The name printed on the crate.');
      })
      ->root();
  }

}

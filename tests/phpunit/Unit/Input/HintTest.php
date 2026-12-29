<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Input;

use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Command;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Tests\Traits\ResetsTranslatorTrait;
use DrevOps\PhpTui\Translation\Translator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the key-hint fragment.
 */
#[CoversClass(Hint::class)]
#[Group('input')]
final class HintTest extends TestCase {

  use ResetsTranslatorTrait;

  public function testLabelIsEnglishWithoutTranslator(): void {
    $hint = new Hint('move', Action::MoveUp, Action::MoveDown);

    $this->assertSame('move', $hint->label);
    $this->assertSame([Action::MoveUp, Action::MoveDown], $hint->actions);
  }

  public function testKeysAreKeptApartFromActions(): void {
    $save = Key::char('s');
    $hint = new Hint('save', Action::Accept, $save);

    $this->assertSame([Action::Accept], $hint->actions);
    $this->assertSame([$save], $hint->keys);
    $this->assertSame([], $hint->commands);
  }

  public function testCommandsAreKeptApartFromKeysAndActions(): void {
    $save = new Command('save', static function (): void {}, 's');
    $open = Key::char('o');
    $hint = new Hint('save', $save, Action::Accept, $open);

    $this->assertSame([Action::Accept], $hint->actions);
    $this->assertSame([$open], $hint->keys);
    $this->assertSame([$save], $hint->commands);
  }

  public function testForTakesTheLabelFromTheFirstCommand(): void {
    $up = new Command('select', static function (): void {}, 'k');
    $down = new Command('next', static function (): void {}, 'j');
    $hint = Hint::for($up, $down);

    $this->assertSame('select', $hint->label);
    $this->assertSame([$up, $down], $hint->commands);
    $this->assertSame([], $hint->actions);
    $this->assertSame([], $hint->keys);
  }

  public function testForTranslatesTheCommandLabel(): void {
    Translator::shared(new Translator('es', [dirname(__DIR__, 2) . '/Fixtures/translations']));

    $hint = Hint::for(new Command('move', static function (): void {}, 'm'));

    $this->assertSame('mover', $hint->label);
  }

  public function testHintIsNotKeptByDefault(): void {
    $this->assertFalse((new Hint('move', Action::MoveUp))->isKept());
    $this->assertFalse(Hint::for(new Command('save', static function (): void {}, 's'))->isKept());
  }

  public function testKeepMarksTheHintAndReturnsIt(): void {
    $hint = new Hint('quit', Action::Quit);

    $this->assertSame($hint, $hint->keep());
    $this->assertTrue($hint->isKept());
    $this->assertTrue($hint->keep()->isKept());
  }

  public function testLabelStaysOnOneLineWithoutControlBytes(): void {
    $command = new Command("pack\n\033[2Jfigs", static function (): void {}, 'p');

    $this->assertSame('pack [2Jfigs', Hint::for($command)->label);
    $this->assertSame('pack [2Jfigs', (new Hint("pack\n\033[2Jfigs", Action::Accept))->label);
  }

  public function testLabelIsTranslated(): void {
    Translator::shared(new Translator('es', [dirname(__DIR__, 2) . '/Fixtures/translations']));

    $hint = new Hint('move', Action::MoveUp);

    $this->assertSame('mover', $hint->label);
  }

}

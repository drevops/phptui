<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit;

use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\Tree;
use DrevOps\PhpTui\Builder\Fixup;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\CollectException;
use DrevOps\PhpTui\Condition\Condition;
use DrevOps\PhpTui\Derive\Derive;
use DrevOps\PhpTui\Handler\Context;
use DrevOps\PhpTui\Schema\SchemaValidator;
use DrevOps\PhpTui\Screen\Collector;
use DrevOps\PhpTui\Tui;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that a supplied answer set cannot get past what the form declares.
 */
#[CoversClass(Collector::class)]
#[CoversClass(Field::class)]
#[CoversClass(SchemaValidator::class)]
#[Group('screen')]
final class UntrustedAnswersTest extends TestCase {

  /**
   * Tests that a value the form refuses fails a collection and a validation.
   *
   * @param \Closure $declare
   *   The panel declaration, with 1 field "x".
   * @param mixed $value
   *   The supplied value.
   * @param string $expected
   *   A part of the reason both give.
   */
  #[DataProvider('dataProviderValueIsRefusedByBothPaths')]
  public function testValueIsRefusedByBothPaths(\Closure $declare, mixed $value, string $expected): void {
    $errors = (new Tui(Form::create('Orchard')->panel('Delivery', 'delivery', $declare)))->validate(['x' => $value]);

    $this->assertCount(1, $errors);
    $this->assertStringContainsString($expected, $errors[0]);

    $this->expectException(CollectException::class);
    $this->expectExceptionMessage($expected);

    $this->collect(Form::create('Orchard')->panel('Delivery', 'delivery', $declare), ['x' => $value]);
  }

  /**
   * Data provider for testValueIsRefusedByBothPaths().
   *
   * @return \Iterator<string,array{\Closure,mixed,string}>
   *   The declaration, the supplied value and a part of the reason.
   */
  public static function dataProviderValueIsRefusedByBothPaths(): \Iterator {
    $crates = static function (PanelBuilder $p): void {
      $p->select('Crates', 'x')->multiple()->minSelections(2)->options(['apple' => 'Apple', 'pear' => 'Pear', '1' => 'Plum']);
    };

    yield 'a loader that found nothing' => [
      static function (PanelBuilder $p): void {
        $p->select('Crate', 'x')->options(static fn(): array => []);
      },
      'apple',
      'value "apple" was not found',
    ];
    yield 'a value outside the loaded options' => [
      static function (PanelBuilder $p): void {
        $p->select('Crate', 'x')->options(static fn(): array => ['pear' => 'Pear']);
      },
      'apple',
      'value "apple" is not one of: pear',
    ];
    yield 'a repeated item does not count twice' => [$crates, ['apple', 'apple'], 'at least 2 items'];
    yield 'a nested list' => [$crates, [['apple'], 'pear'], 'a list of strings'];
    yield 'an item that is not a string' => [$crates, [1, 'pear'], 'a list of strings'];
    yield 'a keyed list' => [$crates, ['a' => 'apple', 'b' => 'pear'], 'a list of strings'];
    yield 'a fractional number' => [
      static function (PanelBuilder $p): void {
        $p->number('Weight', 'x');
      },
      1.5,
      'a whole number',
    ];
    yield 'a number past the integer range' => [
      static function (PanelBuilder $p): void {
        $p->number('Weight', 'x');
      },
      1e30,
      'a whole number',
    ];
    yield 'a value the validator refuses' => [
      static function (PanelBuilder $p): void {
        $p->text('Courier', 'x')->validate(static fn(mixed $value): ?string => $value === 'Coast' ? NULL : 'Only the coast run.');
      },
      'Valley',
      'Only the coast run.',
    ];
    yield 'a value of another shape' => [
      static function (PanelBuilder $p): void {
        $p->template('Crate code', 'x')->pattern('{{orchard}}-{{fruit}}');
      },
      'valley',
      'does not match the template',
    ];
  }

  public function testWholeFloatIsHeldAsAnInteger(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->number('Weight', 'weight')->max(9000);
    });

    $this->assertSame(['weight' => 1200], $this->collect($form, ['weight' => 1200.0]));
    $this->assertSame([], (new Tui($form))->validate(['weight' => 1200.0]));
  }

  public function testValidationReadsTheTransformedValueAsCollectionDoes(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->text('Courier', 'courier')
        ->transform(static fn(string $value): string => trim($value))
        ->validate(static fn(mixed $value): ?string => $value === 'Coast' ? NULL : 'Only the coast run.');
    });

    $this->assertSame([], (new Tui($form))->validate(['courier' => ' Coast ']));
    // A value of the wrong type never reaches the transform.
    $this->assertSame(['Question "courier" must be a string.'], (new Tui($form))->validate(['courier' => 5]));
  }

  public function testValidationUsesTheReusableValidator(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->text('Machine name', 'machine_name');
    });

    $tui = new Tui($form, handler_namespaces: ['DrevOps\\PhpTui\\Tests\\Fixtures\\Handler']);

    $this->assertSame(['Question "machine_name": A machine name is required.'], $tui->validate(['machine_name' => '']));
  }

  public function testValidationErrorsCarryNoControlByte(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->select('Crate', 'crate')->options(['pear' => 'Pear']);
    });

    $errors = (new Tui($form))->validate(['crate' => "apple\033[2J", "basket\033[2J" => 'plum']);

    $this->assertSame(['Question "crate": value "apple[2J" is not one of: pear.', 'Unknown question "basket[2J".'], $errors);
  }

  /**
   * Tests that a refused value of a hidden field reaches no other answer.
   *
   * @param \Closure $declare
   *   What declares the field "label", which reads the hidden field.
   */
  #[DataProvider('dataProviderHiddenValueTheFieldRefusesReachesNoOtherAnswer')]
  public function testHiddenValueTheFieldRefusesReachesNoOtherAnswer(\Closure $declare): void {
    $form = $this->hiddenForm($declare);

    $this->assertSame('Valley', $this->collect($form, ['organic' => FALSE, 'certifier' => '../plum'])['label']);
    $this->assertSame('Coast', $this->collect($form, ['organic' => FALSE, 'certifier' => 'Coast'])['label']);
  }

  /**
   * Data provider for the hidden value tests.
   *
   * @return \Iterator<string,array{\Closure}>
   *   What declares the reading field.
   */
  public static function dataProviderHiddenValueTheFieldRefusesReachesNoOtherAnswer(): \Iterator {
    yield 'through a derive rule' => [static fn(PanelBuilder $p): mixed => $p->text('Label', 'label')->derive(new Derive('{{certifier}}'))];
    yield 'through a computed default' => [static fn(PanelBuilder $p): mixed => $p->text('Label', 'label')->default(static fn(Context $context): mixed => $context->answers['certifier'] ?? '')];
  }

  public function testHiddenValueTheFieldRefusesReachesNoFixup(): void {
    $form = $this->hiddenForm(static fn(PanelBuilder $p): mixed => $p->text('Label', 'label'));
    $supplied = ['organic' => FALSE, 'certifier' => '../plum'];

    $answers = (new Collector(NULL, [new Fixup(set: 'label', from: 'certifier')]))->collect($form->root(), $supplied);

    $this->assertSame('Valley', $answers['label']);
  }

  public function testSessionOpensWithoutTheHiddenValueTheFieldRefuses(): void {
    $form = $this->hiddenForm(static fn(PanelBuilder $p): mixed => $p->text('Label', 'label')->derive(new Derive('{{certifier}}')));

    [$values] = (new Collector())->seed($form->root(), ['organic' => FALSE, 'certifier' => '../plum']);
    $this->assertSame('Valley', $values['label']);

    [$values] = (new Collector())->seed($form->root(), ['organic' => FALSE, 'certifier' => 'Coast']);
    $this->assertSame('Coast', $values['label']);
  }

  public function testSessionKeepsHiddenValueItsLoaderOffers(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->confirm('Organic only?', 'organic');
      $p->select('Crate', 'crate')->options(static fn(): array => ['pear' => 'Pear'])->when(Condition::eq('organic', TRUE));
    });

    [$values] = (new Collector())->seed($form->root(), ['organic' => FALSE, 'crate' => 'pear']);

    $this->assertSame('pear', $values['crate']);
  }

  public function testRevealedFieldIsJudgedAgain(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->confirm('Organic only?', 'organic');
      $p->text('Certifier', 'certifier')->default('Valley')
        ->validate(static fn(mixed $value): ?string => $value === 'plum' ? 'No such certifier.' : NULL)
        ->when(Condition::eq('organic', TRUE));
      $p->text('Label', 'label')->derive(new Derive('{{certifier}}'));
      $p->search('Crate', 'crate')->optionsFrom(static fn(string $query): array => ['pear' => 'Pear'])->when(Condition::eq('label', 'Valley'));
    });

    $answers = $this->collect($form, ['organic' => FALSE, 'certifier' => 'plum', 'crate' => 'pear']);

    $this->assertSame('pear', $answers['crate']);
  }

  public function testAcceptedListHoldsEachItemOnce(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->select('Crates', 'crates')->multiple()->maxSelections(1)->options(['apple' => 'Apple', 'pear' => 'Pear']);
    });
    $field = Tree::fields($form->root())[0];

    $this->assertTrue($field->accept(['apple', 'apple']));
    $this->assertSame(['apple'], $field->value());
  }

  public function testTransformReceivesOnlyTheTypeTheFieldCollects(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->number('Weight', 'weight')->transform(static fn(int $value): int => $value + 1);
      $p->text('Courier', 'courier')->default('Coast')
        ->transform(static fn(string $value): string => trim($value))
        ->validate(static fn(mixed $value): ?string => is_string($value) ? NULL : 'Not a name.');
    });
    [$weight, $courier] = Tree::fields($form->root());

    $this->assertSame([], (new Tui($form))->validate(['weight' => 1200.0]));
    $this->assertSame(1201, $this->collect($form, ['weight' => 1200.0])['weight']);
    $this->assertTrue($weight->accept(1200.0));
    $this->assertSame(1201, $weight->value());
    $this->assertFalse($courier->accept([]));
  }

  public function testHiddenValueRefusedAfterFieldReturnsIsLeftOut(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->confirm('Organic only?', 'organic');
      $p->text('Certifier', 'certifier')->default('Valley')
        ->validate(static fn(mixed $value): ?string => $value === 'plum' ? 'No such certifier.' : NULL)
        ->when(Condition::eq('organic', TRUE));
      $p->text('Label', 'label')->derive(new Derive('{{certifier}}'));
      $p->select('Crate', 'crate')->options(static fn(Context $c): array => ($c->answers['label'] ?? '') === 'Valley' ? ['pear' => 'Pear'] : [])
        ->when(Condition::eq('label', 'Valley'));
      $p->select('Lid', 'lid')->options(static fn(Context $c): array => ($c->answers['crate'] ?? '') === 'pear' ? [] : ['oak' => 'Oak'])
        ->when(Condition::eq('organic', TRUE));
    });

    $answers = $this->collect($form, ['organic' => FALSE, 'certifier' => 'plum', 'crate' => 'pear', 'lid' => 'oak']);

    $this->assertSame('pear', $answers['crate']);
    $this->assertArrayNotHasKey('lid', $answers);
  }

  public function testOptionsLoadedEarlyReadWhatTheirPanelPrepares(): void {
    $rows = [];
    $prepared = 0;
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p) use (&$rows, &$prepared): void {
      $p->preload(static function () use (&$rows, &$prepared): void {
        $rows = ['pear' => 'Pear'];
        $prepared++;
      });
      $p->select('Crate', 'crate')->options(static function () use (&$rows): array {
        return $rows;
      })->discover(static fn(): string => 'pear');
    });

    [$values] = (new Collector())->seed($form->root(), [], new Context('', [], TRUE));

    $this->assertSame('pear', $values['crate']);
    $this->assertSame(1, $prepared);
  }

  public function testHeadlessOptionsReadWhatTheirPanelPrepares(): void {
    $form = static function (): Form {
      $rows = [];

      return Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p) use (&$rows): void {
        $p->preload(static function () use (&$rows): void {
          $rows = ['pear' => 'Pear'];
        });
        $p->select('Crate', 'crate')->options(static function () use (&$rows): array {
          return $rows;
        });
      });
    };

    $this->assertSame([], (new Tui($form()))->validate(['crate' => 'pear']));
    $this->assertSame(['crate' => 'pear'], $this->collect($form(), ['crate' => 'pear']));
  }

  public function testValueComesBackWithTheAnswerItsFieldDependsOn(): void {
    $form = $this->gateForm(static function (PanelBuilder $p): void {
      $p->select('Lid', 'lid')->default('oak')
        ->options(static fn(Context $c): array => ($c->answers['crate'] ?? '') === 'pear' ? ['oak' => 'Oak', 'pine' => 'Pine'] : [])
        ->when(Condition::eq('crate', 'pear'));
    });

    $answers = $this->collect($form, ['organic' => FALSE, 'certifier' => 'plum', 'crate' => 'pear', 'lid' => 'pine']);

    $this->assertSame('pine', $answers['lid']);
  }

  public function testSessionKeepsValuesBesideOneThatHidesItsOwnField(): void {
    $form = $this->gateForm(static function (PanelBuilder $p): void {
      $p->text('Mirror', 'mirror')->derive(new Derive('{{lid}}'));
      $p->select('Lid', 'lid')->default('oak')
        ->options(static fn(Context $c): array => ($c->answers['mirror'] ?? '') === 'pine' ? ['oak' => 'Oak'] : ['oak' => 'Oak', 'pine' => 'Pine'])
        ->when(Condition::ne('mirror', 'pine'));
    });

    [$values] = (new Collector())->seed($form->root(), ['organic' => FALSE, 'certifier' => 'plum', 'crate' => 'pear', 'lid' => 'pine'], new Context());

    $this->assertSame('pear', $values['crate']);
    $this->assertSame('oak', $values['lid']);
  }

  public function testSessionValidatesHiddenValueOfQueryField(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->confirm('Organic only?', 'organic');
      $p->suggest('Certifier', 'certifier')->optionsFrom(static fn(string $query): array => [])
        ->validate(static fn(mixed $value): ?string => $value === '../plum' ? 'No such certifier.' : NULL)
        ->when(Condition::eq('organic', TRUE));
      $p->text('Label', 'label')->derive(new Derive('{{certifier}}'));
    });

    [$refused] = (new Collector())->seed($form->root(), ['organic' => FALSE, 'certifier' => '../plum'], new Context());
    [$kept] = (new Collector())->seed($form->root(), ['organic' => FALSE, 'certifier' => 'plum'], new Context());

    $this->assertSame('', $refused['label']);
    $this->assertSame('plum', $kept['label']);
  }

  public function testValueOfAnotherTypeIsRefusedInsteadOfTransformed(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->text('Courier', 'courier')->transform(static fn(string $value): string => trim($value));
    });

    $this->expectException(CollectException::class);

    $this->collect($form, ['courier' => 5]);
  }

  /**
   * A form whose crate is there only without the refused certifier "plum".
   *
   * @param \Closure $declare
   *   Declares the fields that follow the crate.
   *
   * @return \DrevOps\PhpTui\Builder\Form
   *   The form.
   */
  protected function gateForm(\Closure $declare): Form {
    return Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p) use ($declare): void {
      $p->confirm('Organic only?', 'organic');
      $p->text('Certifier', 'certifier')->default('Valley')
        ->validate(static fn(mixed $value): ?string => $value === 'plum' ? 'No such certifier.' : NULL)
        ->when(Condition::eq('organic', TRUE));
      $p->text('Label', 'label')->derive(new Derive('{{certifier}}'));
      $p->select('Crate', 'crate')->options(static fn(Context $c): array => ($c->answers['label'] ?? '') === 'Valley' ? ['pear' => 'Pear'] : [])
        ->when(Condition::eq('label', 'Valley'));
      $declare($p);
    });
  }

  public function testValueLeftOutIsRefusedWhenItsFieldComesBack(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->text('Certifier', 'certifier')->default('Valley')
        ->validate(static fn(mixed $value): ?string => $value === 'plum' ? 'No such certifier.' : NULL)
        ->when(Condition::eq('label', 'Valley'));
      $p->text('Label', 'label')->derive(new Derive('{{certifier}}'));
    });

    $this->expectException(CollectException::class);
    $this->expectExceptionMessage('Invalid value for field "certifier": No such certifier.');

    $this->collect($form, ['certifier' => 'plum']);
  }

  /**
   * Tests that a path is accepted only inside the start directory.
   *
   * @param string $path
   *   The path, relative to the virtual root.
   * @param bool $is_accepted
   *   Whether it is accepted.
   */
  #[DataProvider('dataProviderPathIsHeldToTheStartDirectory')]
  public function testPathIsHeldToTheStartDirectory(string $path, bool $is_accepted): void {
    vfsStream::setup('orchard', NULL, ['crates' => ['list.csv' => ''], 'crates-old' => ['list.csv' => ''], 'keys.csv' => '']);
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->filePicker('Price list', 'list')->startIn(vfsStream::url('orchard/crates'));
    });

    $errors = (new Tui($form))->validate(['list' => str_replace('ROOT', vfsStream::url('orchard'), $path)]);

    $this->assertSame($is_accepted ? [] : ['Question "list" must be a path inside vfs://orchard/crates.'], $errors);
  }

  /**
   * Data provider for testPathIsHeldToTheStartDirectory().
   *
   * @return \Iterator<string,array{string,bool}>
   *   The path and whether it is accepted.
   */
  public static function dataProviderPathIsHeldToTheStartDirectory(): \Iterator {
    yield 'inside' => ['ROOT/crates/list.csv', TRUE];
    yield 'the directory itself' => ['ROOT/crates', TRUE];
    yield 'inside, by a longer way' => ['ROOT/crates/old/.././list.csv', TRUE];
    yield 'not given' => ['', TRUE];
    yield 'beside it' => ['ROOT/keys.csv', FALSE];
    yield 'above it' => ['ROOT/crates/../keys.csv', FALSE];
    yield 'a directory sharing its prefix' => ['ROOT/crates-old/list.csv', FALSE];
    yield 'on the plain filesystem' => ['/keys.csv', FALSE];
    yield 'on another host' => ['ftp://192.0.2.1/crates/list.csv', FALSE];
  }

  public function testEveryPathOfTheListIsHeldToTheStartDirectory(): void {
    $field = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->filePicker('Price lists', 'lists')->multiple()->startIn('vfs://orchard/crates');
    })->root();

    $errors = (new SchemaValidator($field))->validate(['lists' => ['vfs://orchard/crates/a.csv', 'vfs://orchard/b.csv']]);

    $this->assertSame(['Question "lists" must be a path inside vfs://orchard/crates.'], $errors);
  }

  public function testDetectedValueIsMeasuredAgainstOptionsNotLoadedYet(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->select('Crate', 'crate')->default('pear')->options(static fn(): array => ['pear' => 'Pear'])->discover(static fn(): string => 'apple');
    });

    [$values] = (new Collector())->seed($form->root(), [], new Context('', [], TRUE));

    $this->assertSame(['crate' => 'pear'], $values);
  }

  public function testRefusedListIsNotLookedUp(): void {
    $queries = 0;
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p) use (&$queries): void {
      $p->search('Crates', 'crates')->multiple()->maxSelections(1)->optionsFrom(static function (string $query) use (&$queries): array {
        $queries++;

        return [$query => $query];
      });
    });

    try {
      $this->collect($form, ['crates' => ['apple', 'pear']]);
      $this->fail('The list holds more items than the field takes.');
    }
    catch (CollectException $collect_exception) {
      $this->assertStringContainsString('at most 1 item', $collect_exception->getMessage());
    }

    $this->assertSame(0, $queries);
  }

  public function testFailedLookupMessageCarriesNoControlByte(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->search('Crate', 'crate')->optionsFrom(static fn(string $query): array => throw new \RuntimeException("The pantry\033[2J is shut."));
    });

    $this->expectException(CollectException::class);
    $this->expectExceptionMessage('The pantry[2J is shut.');

    $this->collect($form, ['crate' => 'apple']);
  }

  /**
   * A form whose "certifier" is hidden and refuses a path.
   *
   * @param \Closure $declare
   *   What declares the field that reads it.
   *
   * @return \DrevOps\PhpTui\Builder\Form
   *   The form.
   */
  protected function hiddenForm(\Closure $declare): Form {
    return Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p) use ($declare): void {
      $p->confirm('Organic only?', 'organic');
      $p->text('Certifier', 'certifier')->default('Valley')
        ->validate(static fn(mixed $value): ?string => is_string($value) && str_contains($value, '/') ? 'No paths.' : NULL)
        ->when(Condition::eq('organic', TRUE));
      $declare($p);
    });
  }

  /**
   * Collect a form's answers with no screen.
   *
   * @param \DrevOps\PhpTui\Builder\Form $form
   *   The form.
   * @param array<string,mixed> $supplied
   *   The supplied values.
   *
   * @return array<string,mixed>
   *   The answers.
   */
  protected function collect(Form $form, array $supplied): array {
    return (new Collector())->collect($form->root(), $supplied);
  }

}

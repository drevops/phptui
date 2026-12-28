<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Screen;

use DrevOps\PhpTui\Answers\Provenance;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Builder\Fixup;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\CollectException;
use DrevOps\PhpTui\Condition\Condition;
use DrevOps\PhpTui\Handler\Context;
use DrevOps\PhpTui\Schema\OptionsResolver;
use DrevOps\PhpTui\Schema\SchemaGenerator;
use DrevOps\PhpTui\Schema\SchemaValidator;
use DrevOps\PhpTui\Screen\Collector;
use DrevOps\PhpTui\Tui;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that every check of a collection reads the answers it ends with.
 */
#[CoversClass(Collector::class)]
#[CoversClass(Field::class)]
#[CoversClass(OptionsResolver::class)]
#[Group('screen')]
final class CollectorSettlingTest extends TestCase {

  public function testDependentOptionsFollowTheReconciledAnswer(): void {
    $form = $this->form(static function (PanelBuilder $p): void {
      $p->select('Crop', 'crop')->options(['fruit' => 'Fruit', 'vegetable' => 'Vegetable'])->default('fruit');
      $p->select('Kind', 'kind')->default('citrus')
        ->options(static fn(Context $c): array => ($c->answers['crop'] ?? '') === 'fruit' ? ['citrus' => 'Citrus'] : ['root' => 'Root']);
      $p->select('Item', 'item')
        ->options(static fn(Context $c): array => ($c->answers['kind'] ?? '') === 'citrus' ? ['lemon' => 'Lemon'] : ['carrot' => 'Carrot']);
    });

    $this->expectException(CollectException::class);
    $this->expectExceptionMessage('Invalid value for field "item"');

    (new Collector())->collect($form->root(), ['crop' => 'vegetable', 'item' => 'lemon']);
  }

  public function testDefaultReadsTheNormalizedAnswer(): void {
    $form = $this->form(static function (PanelBuilder $p): void {
      $p->text('Courier', 'courier')->transform(static fn(string $value): string => trim($value));
      $p->text('Label', 'label')->default(static fn(Context $c): string => is_string($c->answers['courier']) ? 'For ' . $c->answers['courier'] : '');
    });

    $this->assertSame('For Coast', (new Collector())->collect($form->root(), ['courier' => ' Coast '])['label']);
  }

  public function testDefaultReadsNoAnswerOfTheWrongType(): void {
    $read = 'unread';
    $form = $this->form(static function (PanelBuilder $p) use (&$read): void {
      $p->text('Courier', 'courier');
      $p->text('Label', 'label')->default(static function (Context $c) use (&$read): string {
        $read = $c->answers['courier'];

        return '';
      });
    });

    try {
      (new Collector())->collect($form->root(), ['courier' => ['Coast']]);
      $this->fail('The courier is not a string.');
    }
    catch (CollectException) {
      $this->assertNull($read);
    }
  }

  public function testRefusedAnswerIsReportedAfterFixupReplacesIt(): void {
    $form = $this->form(static function (PanelBuilder $p): void {
      $p->text('Courier', 'courier')->validate(static fn(mixed $value): ?string => $value === 'plum' ? 'No such courier.' : NULL);
      $p->text('Label', 'label')->default(static fn(Context $c): string => is_string($c->answers['courier']) ? 'For ' . $c->answers['courier'] : '');
      $p->confirm('Pick up?', 'pickup');
    });
    $collector = new Collector(NULL, [new Fixup(set: 'courier', to: 'Coast', when: Condition::eq('pickup', TRUE))]);

    $this->assertSame('Coast', $collector->collect($form->root(), ['courier' => '', 'pickup' => TRUE])['courier']);

    $this->expectException(CollectException::class);
    $this->expectExceptionMessage('No such courier.');

    $collector->collect($form->root(), ['courier' => 'plum', 'pickup' => TRUE]);
  }

  public function testHiddenAnswerDropsNoOtherAnswer(): void {
    $form = $this->form(static function (PanelBuilder $p): void {
      $p->confirm('Organic only?', 'organic');
      $p->text('Orchard', 'orchard')->when(Condition::eq('organic', TRUE));
      $p->select('Crate', 'crate')->default('apple')->required()
        ->options(static fn(Context $c): array => ($c->answers['orchard'] ?? '') === 'Valley' ? ['plum' => 'Plum'] : ['apple' => 'Apple']);
    });

    $answers = (new Collector())->collect($form->root(), ['organic' => FALSE, 'orchard' => 'Valley']);

    $this->assertSame('apple', $answers['crate']);
  }

  public function testConditionsThatExcludeEachOtherStillEnd(): void {
    $form = $this->form(static function (PanelBuilder $p): void {
      $p->text('Name', 'name');
      $p->text('Crate', 'crate')->when(Condition::ne('pallet', 'pear'));
      $p->text('Pallet', 'pallet')->when(Condition::ne('crate', 'apple'));
    });

    $answers = (new Collector())->collect($form->root(), ['crate' => 'apple', 'pallet' => 'pear']);

    $this->assertSame(['name' => '', 'crate' => 'apple', 'pallet' => 'pear'], $answers);
  }

  public function testQuerySourceReadsNoHiddenAnswer(): void {
    $form = $this->form(static function (PanelBuilder $p): void {
      $p->confirm('Organic only?', 'organic');
      $p->text('Orchard', 'orchard')->when(Condition::eq('organic', TRUE));
      $p->search('Crate', 'crate')->optionsFrom(static fn(string $query, array $answers): array => isset($answers['orchard']) ? ['plum' => 'Plum'] : ['apple' => 'Apple']);
    });

    $this->expectException(CollectException::class);
    $this->expectExceptionMessage('value "plum" is not one of: apple');

    (new Collector())->collect($form->root(), ['organic' => FALSE, 'orchard' => 'Valley', 'crate' => 'plum']);
  }

  public function testRefusedAnswerReachesNoQuerySource(): void {
    $queries = 0;
    $form = $this->form(static function (PanelBuilder $p) use (&$queries): void {
      $p->search('Crate', 'crate')->optionsFrom(static function (string $query) use (&$queries): array {
        $queries++;

        return [$query => $query];
      });
      $p->select('Orchard', 'orchard')->options(['valley' => 'Valley']);
    });

    try {
      (new Collector())->collect($form->root(), ['crate' => 'apple', 'orchard' => 'coast']);
      $this->fail('The orchard is not offered.');
    }
    catch (CollectException $collect_exception) {
      $this->assertStringContainsString('"orchard"', $collect_exception->getMessage());
    }

    $this->assertSame(0, $queries);
  }

  public function testLookupStopsAtTheFirstUnknownItem(): void {
    $queries = [];
    $form = $this->form(static function (PanelBuilder $p) use (&$queries): void {
      $p->search('Crates', 'crates')->multiple()->optionsFrom(static function (string $query) use (&$queries): array {
        $queries[] = $query;

        return $query === 'apple' ? ['apple' => 'Apple'] : [];
      });
    });

    try {
      (new Collector())->collect($form->root(), ['crates' => ['apple', 'stone', 'pebble', 'rock']]);
      $this->fail('A stone is not offered.');
    }
    catch (CollectException $collect_exception) {
      $this->assertStringContainsString('"stone"', $collect_exception->getMessage());
    }

    $this->assertSame(['apple', 'stone'], $queries);
  }

  public function testRowsOfAnEarlierQueryAdmitNoDetectedValue(): void {
    $form = $this->form(static function (PanelBuilder $p): void {
      $p->search('Crate', 'crate')->default('')->optionsFrom(static fn(string $query): array => [$query => $query])->discover(static fn(): string => 'pear');
    });
    $collector = new Collector();
    $update = new Context('', [], TRUE);

    $this->assertSame(['crate' => ''], $collector->collect($form->root(), [], $update));
    $this->assertSame(['crate' => 'pear'], $collector->collect($form->root(), ['crate' => 'pear']));
    $this->assertSame(['crate' => ''], $collector->collect($form->root(), [], $update));

    $collector->collect($form->root(), ['crate' => 'pear']);
    [$values] = $collector->seed($form->root(), [], $update);

    $this->assertSame(['crate' => ''], $values);
  }

  public function testRowsOfAnEarlierQueryAreNotDescribed(): void {
    $form = $this->form(static function (PanelBuilder $p): void {
      $p->search('Crate', 'crate')->optionsFrom(static fn(string $query): array => [$query => $query]);
    });
    $validator = new SchemaValidator($form->root());
    $refused = $validator->validate(['crate' => 'pear']);
    $described = (new SchemaGenerator($form->root()))->generate();

    (new Collector())->collect($form->root(), ['crate' => 'pear']);
    $this->assertSame($refused, $validator->validate(['crate' => 'pear']));

    (new Collector())->collect($form->root(), ['crate' => 'pear']);
    $this->assertSame($described, (new SchemaGenerator($form->root()))->generate());
  }

  public function testHiddenDetectedValueKeepsItsOrigin(): void {
    $form = $this->form(static function (PanelBuilder $p): void {
      $p->confirm('Organic only?', 'organic');
      $p->text('Orchard', 'orchard')->discover(static fn(): string => 'Valley')->when(Condition::eq('organic', TRUE));
    });

    [, $provenance, $active] = (new Collector())->seed($form->root(), ['organic' => FALSE], new Context('', [], TRUE));

    $this->assertFalse($active['orchard']);
    $this->assertSame(Provenance::Detected, $provenance['orchard']);
  }

  public function testPasswordDefaultIsNotDescribed(): void {
    $form = $this->form(static function (PanelBuilder $p): void {
      $p->password('Gate code', 'gate')->default('plum-4821');
      $p->password('Shed code', 'shed')->default(static fn(): string => 'pear-4821');
    });
    $tui = new Tui($form);

    $described = json_encode($tui->schema(), JSON_THROW_ON_ERROR) . $tui->agentHelp();

    $this->assertStringNotContainsString('4821', $described);
    $this->assertSame('plum-4821', $tui->collect()->value('gate'));
  }

  /**
   * A form of 1 panel.
   *
   * @param \Closure $declare
   *   Declares its fields.
   *
   * @return \DrevOps\PhpTui\Builder\Form
   *   The form.
   */
  protected function form(\Closure $declare): Form {
    return Form::create('Orchard')->panel('Delivery', 'delivery', $declare);
  }

}

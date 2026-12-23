<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Answers;

use DrevOps\PhpTui\Answers\Answer;
use DrevOps\PhpTui\Answers\Answers;
use DrevOps\PhpTui\Answers\Provenance;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the answers model.
 */
#[CoversClass(Answers::class)]
#[CoversClass(Answer::class)]
#[Group('answers')]
final class AnswersTest extends TestCase {

  public function testAccessors(): void {
    $answers = new Answers(['name' => 'Acme', 'agree' => TRUE], ['name' => Provenance::Edited, 'agree' => Provenance::Default]);

    $this->assertTrue($answers->has('name'));
    $this->assertFalse($answers->has('nope'));
    $this->assertSame('Acme', $answers->value('name'));
    $this->assertNull($answers->value('nope'));
    $this->assertSame(Provenance::Edited, $answers->provenanceOf('name'));
    $this->assertSame(Provenance::Default, $answers->provenanceOf('missing'));
    $this->assertSame(['name' => 'Acme', 'agree' => TRUE], $answers->values);
  }

  public function testToJson(): void {
    $answers = new Answers(['name' => 'Acme', 'mods' => ['a', 'b']]);

    $this->assertSame('{"name":"Acme","mods":["a","b"]}', $answers->toJson());
  }

  public function testWithResultKeepsTheAnswers(): void {
    $answers = new Answers(['name' => 'Acme'], ['name' => Provenance::Edited], [], 'first');
    $resulted = $answers->withResult(['packed' => 3]);

    $this->assertSame('first', $answers->result);
    $this->assertSame(['packed' => 3], $resulted->result);
    $this->assertSame($answers->values, $resulted->values);
    $this->assertSame($answers->provenance, $resulted->provenance);
    $this->assertSame($answers->items, $resulted->items);
  }

  public function testEmpty(): void {
    $answers = new Answers();

    $this->assertNull($answers->result);
    $this->assertSame([], $answers->values);
    $this->assertSame(Provenance::Default, $answers->provenanceOf('x'));
    $this->assertNotInstanceOf(Answer::class, $answers->item('x'));
    $this->assertSame('', $answers->toSummary());
  }

  public function testForTreeSnapshotsQuestions(): void {
    $form = Form::create('T')
      ->panel('General', 'general', function (PanelBuilder $p): void {
        $p->text('Site name', 'name');
        $p->text('Inactive', 'inactive');
        $p->panel('Advanced', 'adv', function (PanelBuilder $sp): void {
          $sp->confirm('Debug', 'debug');
        });
      })
      ->root();

    $answers = Answers::forTree($form, ['name' => 'Acme', 'debug' => TRUE], ['name' => Provenance::Edited]);

    // Snapshots exist only for active questions, in form order.
    $this->assertSame(['name', 'debug'], array_keys($answers->items));

    $name = $answers->item('name');
    $this->assertInstanceOf(Answer::class, $name);
    $this->assertSame('Acme', $name->value);
    $this->assertSame(Provenance::Edited, $name->provenance);
    $this->assertSame('Site name', $name->label);
    $this->assertSame(FieldType::Text, $name->type);
    $this->assertSame(['General'], $name->panels);

    $debug = $answers->item('debug');
    $this->assertInstanceOf(Answer::class, $debug);
    $this->assertSame(Provenance::Default, $debug->provenance);
    $this->assertSame(FieldType::Confirm, $debug->type);
    $this->assertSame(['General', 'Advanced'], $debug->panels);
  }

  public function testForTreeSplitsTemplateAnswerIntoItsParts(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $p): void {
        $p->template('Crate label', 'crate')->pattern('{{orchard}}-{{grade}}');
        $p->text('Name', 'name');
      })
      ->root();

    $answers = Answers::forTree($form, ['crate' => 'valley-a', 'name' => 'Acme'], []);

    // The value stays whole and the parts ride alongside it.
    $this->assertSame('valley-a', $answers->value('crate'));
    $this->assertSame(['orchard' => 'valley', 'grade' => 'a'], $answers->parts('crate'));
    $this->assertSame(['orchard' => 'valley', 'grade' => 'a'], $answers->item('crate')?->parts);

    // Only a template question carries parts.
    $this->assertSame([], $answers->parts('name'));
    $this->assertSame([], $answers->parts('absent'));
  }

  public function testPartsAreEmptyWhenTheAnswerDoesNotMatchTheShape(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $p): void {
        $p->template('Crate label', 'crate')->pattern('{{orchard}}-{{grade}}');
      })
      ->root();

    $answers = Answers::forTree($form, ['crate' => 'nope'], []);

    $this->assertSame([], $answers->parts('crate'));
  }

  public function testToSummaryDelegates(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $p): void {
        $p->text('Name', 'name');
      })
      ->root();

    $summary = Answers::forTree($form, ['name' => 'Acme'], ['name' => Provenance::Edited])->toSummary();

    $this->assertStringContainsString('P', $summary);
    $this->assertStringContainsString('Name: Acme (edited)', $summary);
  }

  public function testToSummaryFollowsColorCapability(): void {
    $form = Form::create('T')
      ->panel('P', 'p', function (PanelBuilder $p): void {
        $p->text('Order at [Basket](https://example.com/basket)', 'name');
      })
      ->root();
    $answers = Answers::forTree($form, ['name' => 'Weekly'], ['name' => Provenance::Edited]);

    $no_color = getenv('NO_COLOR');
    $term = getenv('TERM');

    try {
      // NO_COLOR degrades the linked label to plain text.
      putenv('NO_COLOR=1');
      $this->assertStringContainsString('Order at Basket (https://example.com/basket)', $answers->toSummary());

      // A colour-capable terminal emits the hyperlink escape.
      putenv('NO_COLOR');
      putenv('TERM=xterm-256color');
      $this->assertStringContainsString("\033]8;;https://example.com/basket\007", $answers->toSummary());
    }
    finally {
      putenv($no_color === FALSE ? 'NO_COLOR' : 'NO_COLOR=' . $no_color);
      putenv($term === FALSE ? 'TERM' : 'TERM=' . $term);
    }
  }

  public function testJsonReplacesBytesThatAreNotValidUtf8(): void {
    $answers = new Answers(['courier' => "Valley\xFF", 'crate' => 'pear'], []);

    $this->assertSame('{"courier":"Valley\ufffd","crate":"pear"}', $answers->toJson());
  }

}

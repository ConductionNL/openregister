<?php

/**
 * A journey body reads as ordered steps, their fields and writes, branching and access.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Kernel\Contracts\ConditionHoldsInterface;
use OCA\OpenRegister\Service\Form\JourneyDefinition;
use OCA\OpenRegister\Service\Form\LocalConditionEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Steps, field scope, next rules and access of a stored journey.
 */
#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\LocalConditionEvaluator::class)]
class JourneyDefinitionTest extends TestCase {

	/**
	 * A four-step journey.
	 *
	 * @param array<string, mixed> $overrides Top-level keys to replace.
	 *
	 * @return JourneyDefinition The journey.
	 */
	private function journey(array $overrides=[]): JourneyDefinition {
		$body = array_merge(
			[
				'status' => 'published',
				'access' => 'anonymous',
				'steps' => [
					['id' => 'one', 'type' => 'form', 'fields' => ['a', ['field' => 'b'], ['name' => 'c'], 42], 'next' => [
						['when' => ['field' => 'a', 'value' => 'skip'], 'step' => 'three'],
						['when' => ['field' => 'a', 'value' => 'ghost'], 'step' => 'missing'],
					]],
					['id' => 'two', 'type' => 'form', 'writes' => [['register' => 'r', 'schema' => 's', 'mapping' => ['fields' => [['field' => 'd', 'property' => 'x']]]], 'not-a-write']],
					'not-a-step',
					['id' => 'three', 'type' => 'review', 'fields' => ['e'], 'next' => [['step' => 'one']]],
					['id' => 'two', 'type' => 'form', 'fields' => ['duplicate']],
					['id' => 'four', 'type' => 'confirmation'],
				],
			],
			$overrides
		);

		return new JourneyDefinition(id: 'j', body: $body);
	}//end journey()

	/**
	 * Steps keep declared order; non-arrays and repeated ids are skipped.
	 *
	 * @return void
	 */
	public function testStepsKeepDeclaredOrder(): void {
		$journey = $this->journey();

		$this->assertSame(['one', 'two', 'three', 'four'], $journey->stepIds());
		$this->assertTrue($journey->hasStep(stepId: 'two'));
		$this->assertFalse($journey->hasStep(stepId: 'five'));
		$this->assertSame([], $journey->step(stepId: 'five'));
	}//end testStepsKeepDeclaredOrder()

	/**
	 * A step's fields are its own names and its write mappings' fields.
	 *
	 * @return void
	 */
	public function testAStepsFieldsIncludeItsMappedFields(): void {
		$journey = $this->journey();

		$this->assertSame(['a', 'b', 'c'], $journey->fieldsOf(stepId: 'one'));
		$this->assertSame(['d'], $journey->fieldsOf(stepId: 'two'));
		$this->assertCount(1, $journey->writesOf(stepId: 'two'));
	}//end testAStepsFieldsIncludeItsMappedFields()

	/**
	 * The scope at a step is that step and every step before it, never a later one.
	 *
	 * @return void
	 */
	public function testTheScopeStopsAtTheCurrentStep(): void {
		$journey = $this->journey();

		$this->assertSame(['a', 'b', 'c'], $journey->fieldsInScope(stepId: 'one'));
		$this->assertSame(['a', 'b', 'c', 'd', 'e'], $journey->fieldsInScope(stepId: 'three'));
		$this->assertSame([], $journey->fieldsInScope(stepId: 'five'));
	}//end testTheScopeStopsAtTheCurrentStep()

	/**
	 * The first holding rule decides; a rule to an undeclared step is skipped; otherwise the next declared step.
	 *
	 * @return void
	 */
	public function testNextFollowsTheFirstHoldingRule(): void {
		$journey    = $this->journey();
		$conditions = new LocalConditionEvaluator();

		$this->assertSame('three', $journey->nextAfter(stepId: 'one', holds: self::holds(conditions: $conditions, answers: ['a' => 'skip'])));
		$this->assertSame('two', $journey->nextAfter(stepId: 'one', holds: self::holds(conditions: $conditions, answers: ['a' => 'ghost'])));
		$this->assertSame('one', $journey->nextAfter(stepId: 'three', holds: self::holds(conditions: $conditions, answers: [])));
		$this->assertNull($journey->nextAfter(stepId: 'four', holds: self::holds(conditions: $conditions, answers: [])));
		$this->assertNull($journey->nextAfter(stepId: 'five', holds: self::holds(conditions: $conditions, answers: [])));
	}//end testNextFollowsTheFirstHoldingRule()

	/**
	 * Access is read, never inferred; the object form `{ level }` is accepted.
	 *
	 * @return void
	 */
	public function testAccessIsNeverInferred(): void {
		$this->assertSame('anonymous', $this->journey()->access());
		$this->assertSame('minTrust', $this->journey(overrides: ['access' => ['level' => 'minTrust']])->access());
		$this->assertNull($this->journey(overrides: ['access' => null])->access());
		$this->assertNull($this->journey(overrides: ['access' => 'public'])->access());
	}//end testAccessIsNeverInferred()

	/**
	 * Published by status or flag, otherwise not.
	 *
	 * @return void
	 */
	public function testPublishedByStatusOrFlag(): void {
		$this->assertTrue($this->journey()->isPublished());
		$this->assertTrue($this->journey(overrides: ['status' => 'draft', 'published' => true])->isPublished());
		$this->assertFalse($this->journey(overrides: ['status' => 'draft'])->isPublished());
	}//end testPublishedByStatusOrFlag()

	/**
	 * A repeated write's own item fields are read from the list answer, not asked; a field entry
	 * without a name is no field, and a `next` rule that is no map is skipped.
	 *
	 * @return void
	 */
	public function testItemFieldsNamelessEntriesAndNonMapRulesAreSkipped(): void {
		$journey = new JourneyDefinition(id: 'j', body: [
			'status' => 'published',
			'steps' => [
				[
					'id' => 'products',
					'type' => 'form',
					'fields' => [['label' => 'Unnamed'], 'aanvrager'],
					'writes' => [[
						'register' => 'r',
						'schema' => 'product',
						'forEach' => 'producten',
						'mapping' => ['fields' => [['field' => JourneyDefinition::ITEM_PREFIX . 'naam'], ['field' => 'bundel']]],
					]],
					'next' => ['done', ['step' => 'done']],
				],
				['id' => 'done', 'type' => 'confirmation'],
			],
		]);

		$this->assertSame(['aanvrager', 'bundel'], $journey->fieldsOf(stepId: 'products'));
		$this->assertSame('done', $journey->nextAfter(stepId: 'products', holds: self::holds(conditions: new LocalConditionEvaluator(), answers: [])));
	}//end testItemFieldsNamelessEntriesAndNonMapRulesAreSkipped()

	/**
	 * Without `forEach`, a field that happens to start with the item prefix is asked like any other.
	 *
	 * @return void
	 */
	public function testTheItemPrefixOnlyMattersOnARepeatedWrite(): void {
		$journey = new JourneyDefinition(id: 'j', body: [
			'steps' => [[
				'id' => 'one',
				'type' => 'form',
				'writes' => [['register' => 'r', 'schema' => 's', 'forEach' => ' ', 'mapping' => ['fields' => [['field' => 'item.naam']]]]],
			]],
		]);

		$this->assertSame(['item.naam'], $journey->fieldsOf(stepId: 'one'));
	}//end testTheItemPrefixOnlyMattersOnARepeatedWrite()

	/**
	 * A field's declaration is the first in scope that names it; empty ids, `key` names,
	 * non-map `when`s and an undeclared step read as absent.
	 *
	 * @return void
	 */
	public function testFieldDeclarationsEmptyIdsAndNonMapConditions(): void {
		$journey = new JourneyDefinition(id: 'j', body: [
			'steps' => [
				['id' => '', 'type' => 'form', 'fields' => ['ghost']],
				['id' => 'one', 'type' => 'form', 'fields' => [['key' => 'producten', 'type' => 'list'], ['field' => ''], 7], 'next' => [
					['when' => 'always', 'step' => 'three'],
					['when' => ['field' => 'x', 'value' => 'y'], 'step' => 'three'],
				]],
				['id' => 'two', 'type' => 'form', 'fields' => ['producten', 'late']],
				['id' => 'three', 'type' => 'review'],
			],
		]);

		$this->assertSame(['one', 'two', 'three'], $journey->stepIds());
		$this->assertSame(['key' => 'producten', 'type' => 'list'], $journey->fieldDeclarationInScope(stepId: 'two', name: 'producten'));
		$this->assertSame('late', $journey->fieldDeclarationInScope(stepId: 'two', name: 'late'));
		$this->assertNull($journey->fieldDeclarationInScope(stepId: 'one', name: 'late'));
		$this->assertNull($journey->fieldDeclarationInScope(stepId: 'one', name: ''));
		$this->assertNull($journey->fieldDeclarationInScope(stepId: 'nope', name: 'producten'));
		$this->assertSame(['producten'], $journey->fieldsOf(stepId: 'one'));
		$this->assertSame('two', $journey->nextAfter(stepId: 'one', holds: self::holds(conditions: new LocalConditionEvaluator(), answers: ['x' => 'z'])));
		$this->assertSame('three', $journey->nextAfter(stepId: 'one', holds: self::holds(conditions: new LocalConditionEvaluator(), answers: ['x' => 'y'])));
		$this->assertNull($journey->nextAfter(stepId: 'three', holds: self::holds(conditions: new LocalConditionEvaluator(), answers: [])));
		$this->assertNull($journey->nextAfter(stepId: 'nope', holds: self::holds(conditions: new LocalConditionEvaluator(), answers: [])));
	}//end testFieldDeclarationsEmptyIdsAndNonMapConditions()

	/**
	 * The journey asks the Kernel port whether a `next` rule holds: whatever the port answers
	 * decides the branch, and the Processes evaluator is one such port.
	 *
	 * @return void
	 */
	public function testNextAfterAsksTheConditionPort(): void {
		$journey = new JourneyDefinition(id: 'j', body: [
			'steps' => [
				['id' => 'one', 'type' => 'form', 'next' => [['when' => ['field' => 'x', 'value' => 'y'], 'step' => 'three']]],
				['id' => 'two', 'type' => 'form'],
				['id' => 'three', 'type' => 'review'],
			],
		]);
		$always = new class implements ConditionHoldsInterface {
			public function holds(array $condition, array $values): bool {
				return true;
			}
		};
		$never  = new class implements ConditionHoldsInterface {
			public function holds(array $condition, array $values): bool {
				return false;
			}
		};

		$this->assertInstanceOf(ConditionHoldsInterface::class, new LocalConditionEvaluator());
		$this->assertSame('three', $journey->nextAfter(stepId: 'one', holds: self::holds(conditions: $always, answers: [])));
		$this->assertSame('two', $journey->nextAfter(stepId: 'one', holds: self::holds(conditions: $never, answers: ['x' => 'y'])));
	}//end testNextAfterAsksTheConditionPort()

	/**
	 * Whether a `when` holds for the answers, as the run service asks it.
	 *
	 * @param ConditionHoldsInterface $conditions The condition port.
	 * @param array<string, mixed>    $answers    The answers so far.
	 *
	 * @return callable(array<mixed>): bool
	 */
	private static function holds(ConditionHoldsInterface $conditions, array $answers): callable {
		return static fn (array $when): bool => $conditions->holds(condition: $when, values: $answers);
	}//end holds()
}//end class

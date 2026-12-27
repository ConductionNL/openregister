<?php

/**
 * JourneyWriteTargetFindingsTest — where the items of a repeating write go:
 * the item field that picks a target, a register and schema on every target,
 * and a target for every value the list can hold.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Form
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\JourneyListField;
use OCA\OpenRegister\Service\Form\JourneyRepeatingWriteCheck;
use OCA\OpenRegister\Service\Form\JourneyWriteTargetFindings;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Form\JourneyWriteTargetFindings
 * @uses   \OCA\OpenRegister\Service\Form\JourneyListField
 */
class JourneyWriteTargetFindingsTest extends TestCase {

	private function targets(): JourneyWriteTargetFindings {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(str_replace(['%1$s', '%2$s'], '%s', $text), $parameters)
		);

		return new JourneyWriteTargetFindings(l10n: $l10n);
	}//end targets()

	private function list(): JourneyListField {
		return new JourneyListField(
			declaration: ['key' => 'producten', 'type' => 'product-list', 'columns' => [['key' => 'product', 'options' => ['parkeren', 'afval']]]]
		);
	}//end list()

	public function testCompleteTargetsHaveNoFindings(): void {
		$write = [
			'forEach' => 'producten',
			'targetBy' => 'product',
			'targets' => ['parkeren' => ['register' => 'r', 'schema' => 'p'], 'afval' => ['register' => 'r', 'schema' => 'a']],
		];

		$this->assertSame([], $this->targets()->findings(write: $write, list: $this->list()));
	}//end testCompleteTargetsHaveNoFindings()

	public function testTargetsWithoutTargetByAreRefused(): void {
		$write = ['forEach' => 'producten', 'targetBy' => '  ', 'targets' => ['parkeren' => ['register' => 'r', 'schema' => 'p']]];

		$this->assertSame(
			[['code' => JourneyRepeatingWriteCheck::TARGET_BY_MISSING, 'message' => 'Name the item field that picks the target, usually the product.']],
			$this->targets()->findings(write: $write, list: null)
		);
	}//end testTargetsWithoutTargetByAreRefused()

	public function testTargetWithoutSchemaAndValueWithoutTargetAreNamedByTheirValue(): void {
		$write = ['forEach' => 'producten', 'targetBy' => 'product', 'targets' => ['parkeren' => ['register' => 'r', 'schema' => ' ']]];

		$this->assertSame(
			[
				['code' => JourneyRepeatingWriteCheck::TARGET_INVALID, 'message' => 'parkeren: the target needs a register and a schema.', 'product' => 'parkeren'],
				['code' => JourneyRepeatingWriteCheck::TARGET_MISSING, 'message' => 'afval can be chosen for product, but the write has no target for it.', 'product' => 'afval'],
			],
			$this->targets()->findings(write: $write, list: $this->list())
		);
	}//end testTargetWithoutSchemaAndValueWithoutTargetAreNamedByTheirValue()

	public function testMissingTargetsAreOnlyJudgedAgainstAList(): void {
		$write = ['forEach' => 'producten', 'targetBy' => 'product', 'targets' => ['parkeren' => ['register' => 'r', 'schema' => 'p']]];

		$this->assertSame([], $this->targets()->findings(write: $write, list: null));
	}//end testMissingTargetsAreOnlyJudgedAgainstAList()

	public function testWriteWithoutTargetsHasNoFindings(): void {
		$this->assertSame([], $this->targets()->findings(write: ['forEach' => 'producten', 'targetBy' => 'product'], list: $this->list()));
	}//end testWriteWithoutTargetsHasNoFindings()

	public function testTargetsOfKeysByValueAsTextAndReadsANonArrayTargetAsEmpty(): void {
		$write = ['targets' => [12 => ['register' => 'r', 'schema' => 's'], 'afval' => 'not a target']];

		$this->assertSame(['12' => ['register' => 'r', 'schema' => 's'], 'afval' => []], $this->targets()->targetsOf(write: $write));
	}//end testTargetsOfKeysByValueAsTextAndReadsANonArrayTargetAsEmpty()

	public function testTargetsOfIsEmptyForAListOrNoTargets(): void {
		$targets = $this->targets();

		$this->assertSame([], $targets->targetsOf(write: []));
		$this->assertSame([], $targets->targetsOf(write: ['targets' => []]));
		$this->assertSame([], $targets->targetsOf(write: ['targets' => [['register' => 'r']]]));
		$this->assertSame([], $targets->targetsOf(write: ['targets' => 'parkeren']));
	}//end testTargetsOfIsEmptyForAListOrNoTargets()
}//end class

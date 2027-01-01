<?php

/**
 * Unit tests for RequiredWhenRefusals.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Kernel\Contracts\Core\RequiredWhenRefusalsInterface;
use OCA\OpenRegister\Service\Schemas\RequiredWhenRefusals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The write listener's `requiredWhen` check, as Core answers it through the port.
 *
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Schemas\RequiredWhenRefusals::class)]
class RequiredWhenRefusalsTest extends TestCase {

	/**
	 * A schema with one single-condition and one all-conditions rule, and a property that is no array.
	 *
	 * @return array<string, mixed>
	 */
	private function properties(): array {
		return [
			'legacyFlag' => 'string',
			'requestType' => ['type' => 'string'],
			'complaintCategory' => [
				'type' => 'string',
				'x-openregister-required-when' => ['field' => 'requestType', 'op' => 'eq', 'value' => 'Klacht'],
			],
			'isCompany' => ['type' => 'boolean'],
			'amount' => ['type' => 'number'],
			'kvkNummer' => [
				'type' => 'string',
				'x-openregister-required-when' => [
					['field' => 'isCompany', 'op' => 'eq', 'value' => true],
					['field' => 'amount', 'op' => 'gt', 'value' => 1000],
				],
			],
		];
	}

	public function testItIsThePort(): void {
		$this->assertInstanceOf(RequiredWhenRefusalsInterface::class, new RequiredWhenRefusals());
	}

	public function testAHoldingRuleWithAnEmptyValueIsRefused(): void {
		$refusals = (new RequiredWhenRefusals())->refusalsFor($this->properties(), ['requestType' => 'Klacht', 'complaintCategory' => '']);

		$this->assertCount(1, $refusals);
		$this->assertSame('complaintCategory', $refusals[0]['property']);
		$this->assertNotSame('', $refusals[0]['message']);
	}

	public function testAFilledValueOrARuleThatDoesNotHoldPasses(): void {
		$rules = new RequiredWhenRefusals();

		$this->assertSame([], $rules->refusalsFor($this->properties(), ['requestType' => 'Klacht', 'complaintCategory' => 'Bejegening']));
		$this->assertSame([], $rules->refusalsFor($this->properties(), ['requestType' => 'Vraag']));
	}

	public function testEveryConditionMustHold(): void {
		$rules = new RequiredWhenRefusals();

		$this->assertSame([], $rules->refusalsFor($this->properties(), ['isCompany' => true, 'amount' => 500]));

		$refusals = $rules->refusalsFor($this->properties(), ['isCompany' => true, 'amount' => 5000]);
		$this->assertSame(['kvkNummer'], array_column($refusals, 'property'));
	}

	public function testNoPropertiesMeansNoRefusals(): void {
		$this->assertSame([], (new RequiredWhenRefusals())->refusalsFor([], ['requestType' => 'Klacht']));
	}
	/**
	 * An empty list counts as empty, as an empty string does.
	 *
	 * @return void
	 */
	public function testAnEmptyListCountsAsEmpty(): void {
		$refusals = (new RequiredWhenRefusals())->refusalsFor(
			properties: $this->properties(),
			data: ['requestType' => 'Klacht', 'complaintCategory' => []]
		);

		$this->assertSame(expected: ['complaintCategory'], actual: array_column($refusals, 'property'));
	}//end testAnEmptyListCountsAsEmpty()

	/**
	 * Every broken rule is named, in the order of the schema, integer property names included.
	 *
	 * @return void
	 */
	public function testEveryBrokenRuleIsNamedInSchemaOrder(): void {
		$properties = $this->properties();
		$properties['complaintDate'] = [
			'type' => 'string',
			'x-openregister-required-when' => ['field' => 'requestType', 'op' => 'eq', 'value' => 'Klacht'],
		];
		$properties[7] = ['type' => 'string', 'x-openregister-required-when' => ['field' => 'requestType', 'op' => 'notEmpty']];

		$refusals = (new RequiredWhenRefusals())->refusalsFor(properties: $properties, data: ['requestType' => 'Klacht']);

		$this->assertSame(expected: ['complaintCategory', 'complaintDate', '7'], actual: array_column($refusals, 'property'));
		$this->assertSame(expected: 'Required when requestType notEmpty', actual: $refusals[2]['message']);
	}//end testEveryBrokenRuleIsNamedInSchemaOrder()
}//end class

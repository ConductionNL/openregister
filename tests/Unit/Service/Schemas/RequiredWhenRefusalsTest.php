<?php

/**
 * A write is refused for each property whose required-when rule holds while its value is empty.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Service\Schemas\RequiredWhenRefusals;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Schemas\RequiredWhenRefusals
 */
final class RequiredWhenRefusalsTest extends TestCase {

	/**
	 * The schema properties of the tests: a category required for a complaint, and a plain field.
	 *
	 * @return array<string, mixed>
	 */
	private function properties(): array {
		return [
			'requestType'       => ['type' => 'string'],
			'complaintCategory' => [
				'type'                         => 'string',
				'x-openregister-required-when' => ['field' => 'requestType', 'op' => 'eq', 'value' => 'Klacht'],
			],
			'note'              => 'not a property map',
		];
	}//end properties()

	/**
	 * A complaint without a category is refused for that property, with a sentence.
	 *
	 * @return void
	 */
	public function testAnEmptyValueUnderAHoldingRuleIsRefused(): void {
		$refusals = (new RequiredWhenRefusals())->refusals(properties: $this->properties(), data: ['requestType' => 'Klacht', 'complaintCategory' => '']);

		self::assertCount(1, $refusals);
		self::assertSame('complaintCategory', $refusals[0]['property']);
		self::assertNotSame('', $refusals[0]['message']);
	}//end testAnEmptyValueUnderAHoldingRuleIsRefused()

	/**
	 * A filled value, or a rule that does not hold, refuses nothing.
	 *
	 * @return void
	 */
	public function testAFilledValueOrARuleThatDoesNotHoldPasses(): void {
		$check = new RequiredWhenRefusals();

		self::assertSame([], $check->refusals(properties: $this->properties(), data: ['requestType' => 'Klacht', 'complaintCategory' => 'Service']));
		self::assertSame([], $check->refusals(properties: $this->properties(), data: ['requestType' => 'Vraag']));
		self::assertSame([], $check->refusals(properties: [], data: ['requestType' => 'Klacht']));
	}//end testAFilledValueOrARuleThatDoesNotHoldPasses()
}//end class

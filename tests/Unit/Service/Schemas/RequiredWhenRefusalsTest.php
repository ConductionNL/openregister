<?php

/**
 * RequiredWhenRefusals reads each property's required-when declaration against a write.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Kernel\Contracts\Core\RequiredWhenRefusalsInterface;
use OCA\OpenRegister\Service\Schemas\RequiredWhenRefusals;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Schemas\RequiredWhenRefusals
 */
final class RequiredWhenRefusalsTest extends TestCase {

	/**
	 * A schema with one single-condition and one two-condition declaration.
	 *
	 * @return array<string, mixed>
	 */
	private static function properties(): array {
		return [
			'requestType' => ['type' => 'string'],
			'complaintReason' => [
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
			'legacyFlag' => 'string',
		];
	}//end properties()

	/**
	 * The class is the port's implementation.
	 *
	 * @return void
	 */
	public function testItImplementsThePort(): void {
		$this->assertInstanceOf(expected: RequiredWhenRefusalsInterface::class, actual: new RequiredWhenRefusals());
	}//end testItImplementsThePort()

	/**
	 * A property whose condition holds and whose value is empty is refused, with the rule described.
	 *
	 * @return void
	 */
	public function testAnEmptyValueWhoseConditionHoldsIsRefused(): void {
		$refusals = (new RequiredWhenRefusals())->refusals(
			properties: self::properties(),
			data: ['requestType' => 'Klacht', 'complaintReason' => '']
		);

		$this->assertSame(
			expected: [['property' => 'complaintReason', 'message' => 'Required when requestType eq Klacht']],
			actual: $refusals
		);
	}//end testAnEmptyValueWhoseConditionHoldsIsRefused()

	/**
	 * Every condition must hold: one that does not leaves the property optional.
	 *
	 * @return void
	 */
	public function testAllConditionsMustHold(): void {
		$service = new RequiredWhenRefusals();

		$this->assertSame(
			expected: [],
			actual: $service->refusals(properties: self::properties(), data: ['isCompany' => true, 'amount' => 500])
		);
		$this->assertSame(
			expected: ['kvkNummer'],
			actual: array_column($service->refusals(properties: self::properties(), data: ['isCompany' => true, 'amount' => 5000]), 'property')
		);
	}//end testAllConditionsMustHold()

	/**
	 * A filled value, a condition that does not hold and a property that is not an array refuse nothing.
	 *
	 * @return void
	 */
	public function testNothingIsRefusedWhenTheValueIsGiven(): void {
		$this->assertSame(
			expected: [],
			actual: (new RequiredWhenRefusals())->refusals(
				properties: self::properties(),
				data: ['requestType' => 'Klacht', 'complaintReason' => 'Late delivery', 'isCompany' => false]
			)
		);
		$this->assertSame(expected: [], actual: (new RequiredWhenRefusals())->refusals(properties: [], data: []));
	}//end testNothingIsRefusedWhenTheValueIsGiven()
}//end class

<?php

/**
 * Unit tests for RequiredWhenRefusals.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Kernel\Contracts\Core\RequiredWhenRefusalsInterface;
use OCA\OpenRegister\Service\Schemas\RequiredWhenDeclaration;
use OCA\OpenRegister\Service\Schemas\RequiredWhenRefusals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The required-when rules of a schema, judged on one object.
 */
#[CoversClass(RequiredWhenRefusals::class)]
#[UsesClass(RequiredWhenDeclaration::class)]
final class RequiredWhenRefusalsTest extends TestCase {

	/**
	 * The schema the cases use: a complaint category required when the request is a complaint.
	 *
	 * @return array<string, mixed> The properties.
	 */
	private function properties(): array {
		return [
			'requestType' => ['type' => 'string'],
			'complaintCategory' => [
				'type' => 'string',
				'x-openregister-required-when' => ['field' => 'requestType', 'op' => 'eq', 'value' => 'Klacht'],
			],
		];
	}//end properties()

	/**
	 * The class is what the Processes guard reaches through the Kernel port.
	 *
	 * @return void
	 */
	public function testItIsTheKernelPort(): void {
		$this->assertInstanceOf(expected: RequiredWhenRefusalsInterface::class, actual: new RequiredWhenRefusals());
	}//end testItIsTheKernelPort()

	/**
	 * A property left empty while its condition holds is refused, with the condition in the message.
	 *
	 * @return void
	 */
	public function testAnEmptyPropertyWhoseConditionHoldsIsRefused(): void {
		$refusals = (new RequiredWhenRefusals())->refusals(properties: $this->properties(), data: ['requestType' => 'Klacht']);

		$this->assertSame(expected: [['property' => 'complaintCategory', 'message' => 'Required when requestType eq Klacht']], actual: $refusals);
	}//end testAnEmptyPropertyWhoseConditionHoldsIsRefused()

	/**
	 * An empty string and an empty list count as empty too.
	 *
	 * @return void
	 */
	public function testAnEmptyStringOrListCountsAsEmpty(): void {
		$rules = new RequiredWhenRefusals();

		$emptyString = $rules->refusals(properties: $this->properties(), data: ['requestType' => 'Klacht', 'complaintCategory' => '']);
		$emptyList = $rules->refusals(properties: $this->properties(), data: ['requestType' => 'Klacht', 'complaintCategory' => []]);

		$this->assertCount(expectedCount: 1, haystack: $emptyString);
		$this->assertCount(expectedCount: 1, haystack: $emptyList);
	}//end testAnEmptyStringOrListCountsAsEmpty()

	/**
	 * A filled property passes while its condition holds.
	 *
	 * @return void
	 */
	public function testAFilledPropertyPasses(): void {
		$refusals = (new RequiredWhenRefusals())->refusals(
			properties: $this->properties(),
			data: ['requestType' => 'Klacht', 'complaintCategory' => 'Service']
		);

		$this->assertSame(expected: [], actual: $refusals);
	}//end testAFilledPropertyPasses()

	/**
	 * An empty property passes while its condition does not hold.
	 *
	 * @return void
	 */
	public function testAnEmptyPropertyPassesWhenItsConditionDoesNotHold(): void {
		$refusals = (new RequiredWhenRefusals())->refusals(properties: $this->properties(), data: ['requestType' => 'Vraag']);

		$this->assertSame(expected: [], actual: $refusals);
	}//end testAnEmptyPropertyPassesWhenItsConditionDoesNotHold()

	/**
	 * A property that is not an object is skipped, and the scan goes on to the next one.
	 *
	 * @return void
	 */
	public function testAPropertyThatIsNotAnObjectIsSkipped(): void {
		$properties = (['legacyFlag' => 'string'] + $this->properties());

		$refusals = (new RequiredWhenRefusals())->refusals(properties: $properties, data: ['requestType' => 'Klacht']);

		$this->assertSame(expected: ['complaintCategory'], actual: array_column($refusals, 'property'));
	}//end testAPropertyThatIsNotAnObjectIsSkipped()

	/**
	 * Every broken rule is named, in the order of the schema, so a client fixes them in one round trip.
	 *
	 * @return void
	 */
	public function testEveryBrokenRuleIsNamed(): void {
		$properties = $this->properties();
		$properties['complaintDate'] = [
			'type' => 'string',
			'x-openregister-required-when' => ['field' => 'requestType', 'op' => 'eq', 'value' => 'Klacht'],
		];
		$properties[7] = ['type' => 'string', 'x-openregister-required-when' => ['field' => 'requestType', 'op' => 'notEmpty']];

		$refusals = (new RequiredWhenRefusals())->refusals(properties: $properties, data: ['requestType' => 'Klacht']);

		$this->assertSame(expected: ['complaintCategory', 'complaintDate', '7'], actual: array_column($refusals, 'property'));
		$this->assertSame(expected: 'Required when requestType notEmpty', actual: $refusals[2]['message']);
	}//end testEveryBrokenRuleIsNamed()

	/**
	 * A schema without any rule refuses nothing.
	 *
	 * @return void
	 */
	public function testASchemaWithoutRulesRefusesNothing(): void {
		$refusals = (new RequiredWhenRefusals())->refusals(properties: ['name' => ['type' => 'string']], data: []);

		$this->assertSame(expected: [], actual: $refusals);
	}//end testASchemaWithoutRulesRefusesNothing()
}//end class

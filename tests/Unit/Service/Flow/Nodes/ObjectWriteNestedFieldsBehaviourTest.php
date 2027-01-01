<?php

/**
 * ObjectWritePayload: a nested field map is templated, and the payload is cast to the schema's scalar types.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePayload;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlan;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteTypes;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePayload::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteTypes::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ObjectWriteNestedFieldsBehaviourTest extends TestCase {

	/**
	 * An address with an integer house number, as an organisation schema declares it.
	 *
	 * @var array<string, mixed>
	 */
	private const PROPERTIES = [
		'kvkNumber' => ['type' => 'string'],
		'address'   => [
			'type'       => 'object',
			'properties' => [
				'streetName'  => ['type' => 'string'],
				'houseNumber' => ['type' => 'integer'],
				'postcode'    => ['type' => 'string'],
				'place'       => ['type' => 'string'],
			],
		],
		'employees' => ['type' => ['integer', 'null']],
		'turnover'  => ['type' => 'number'],
		'active'    => ['type' => 'boolean'],
	];

	/**
	 * The case answers a transition writes from, the house number as text as a form sends it.
	 *
	 * @var array<string, mixed>
	 */
	private const ITEM = [
		'answers' => [
			'kvkNummer'        => '90412736',
			'nieuweStraatnaam' => 'Korenmolenstraat',
			'nieuwHuisnummer'  => '8',
			'nieuwePostcode'   => '3812PL',
			'nieuwePlaats'     => 'Amersfoort',
		],
	];

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-an-address-is-written-from-case-answers
	 */
	public function testANestedFieldMapIsTemplatedAndCastToTheSchemaTypes(): void {
		$payload = $this->build([
			'kvkNumber' => '{{answers.kvkNummer}}',
			'address'   => [
				'streetName'  => '{{answers.nieuweStraatnaam}}',
				'houseNumber' => '{{answers.nieuwHuisnummer}}',
				'postcode'    => '{{answers.nieuwePostcode}}',
				'place'       => '{{answers.nieuwePlaats}}',
			],
		]);

		self::assertSame(
			[
				'kvkNumber' => '90412736',
				'address'   => ['streetName' => 'Korenmolenstraat', 'houseNumber' => 8, 'postcode' => '3812PL', 'place' => 'Amersfoort'],
			],
			$payload
		);
	}//end testANestedFieldMapIsTemplatedAndCastToTheSchemaTypes()

	public function testAMissingNestedValueIsOmittedAndAnAllMissingMapIsDropped(): void {
		$payload = $this->build([
			'address' => ['streetName' => '{{answers.nieuweStraatnaam}}', 'houseNumber' => '{{answers.absent}}'],
			'other'   => ['x' => '{{answers.absent}}'],
		]);

		self::assertSame(['address' => ['streetName' => 'Korenmolenstraat']], $payload);
	}//end testAMissingNestedValueIsOmittedAndAnAllMissingMapIsDropped()

	/**
	 * Scenario "An empty nested object is omitted rather than sent": a nested key whose value resolves to nothing is absent, never `{}` and never null.
	 *
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-an-empty-nested-object-is-omitted-rather-than-sent
	 *
	 * @return void
	 */
	public function testAnUnresolvedNestedValueIsAbsentNotEmptyAndNotNull(): void {
		$payload = $this->build(fields: [
			'address' => ['streetName' => '{{answers.nieuweStraatnaam}}', 'houseNumber' => '{{answers.absent}}'],
			'other'   => ['x' => '{{answers.absent}}'],
		]);

		self::assertArrayNotHasKey(key: 'houseNumber', array: $payload['address']);
		self::assertArrayNotHasKey(key: 'other', array: $payload);
		self::assertFalse(condition: in_array(needle: [], haystack: $payload, strict: true));
		self::assertFalse(condition: in_array(needle: null, haystack: $payload, strict: true));
		self::assertFalse(condition: in_array(needle: null, haystack: $payload['address'], strict: true));
	}//end testAnUnresolvedNestedValueIsAbsentNotEmptyAndNotNull()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-missing-nested-value-fails-with-its-path
	 */
	public function testAMissingNestedValueFailsUnderOnMissingFailWithItsDottedPath(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('address.houseNumber');

		$this->build(['address' => ['houseNumber' => '{{answers.absent}}']], ['onMissing' => 'fail']);
	}//end testAMissingNestedValueFailsUnderOnMissingFailWithItsDottedPath()

	public function testAListIsALiteral(): void {
		self::assertSame(['tags' => ['{{answers.kvkNummer}}', 'b']], $this->build(['tags' => ['{{answers.kvkNummer}}', 'b']]));
	}//end testAListIsALiteral()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-text-that-is-not-a-number-stays-text
	 */
	public function testOnlyTextThatIsExactlyTheValueIsCast(): void {
		self::assertSame(
			[
				'address'   => ['houseNumber' => 'acht'],
				'employees' => 12,
				'turnover'  => 1250.5,
				'active'    => true,
				'kvkNumber' => '90412736',
				'undeclared' => '7',
			],
			ObjectWriteTypes::cast(
				payload: [
					'address'    => ['houseNumber' => 'acht'],
					'employees'  => ' 12 ',
					'turnover'   => '1250.5',
					'active'     => 'TRUE',
					'kvkNumber'  => '90412736',
					'undeclared' => '7',
				],
				properties: self::PROPERTIES
			)
		);

		self::assertSame(['employees' => '99999999999999999999'], ObjectWriteTypes::cast(['employees' => '99999999999999999999'], self::PROPERTIES));
		self::assertSame(['address' => ['houseNumber' => 8]], ObjectWriteTypes::cast(['address' => ['houseNumber' => '08']], self::PROPERTIES));
	}//end testOnlyTextThatIsExactlyTheValueIsCast()

	/**
	 * Build the payload for a field mapping against the fixed item.
	 *
	 * @param array<string, mixed> $fields The field mapping.
	 * @param array<string, mixed> $extra  Further step configuration.
	 *
	 * @return array The payload.
	 */
	private function build(array $fields, array $extra = []): array {
		$schema = new Schema();
		$schema->setProperties(self::PROPERTIES);
		$plan = new ObjectWritePlan(
			config: array_merge(['fields' => $fields], $extra),
			owner: $this->createMock(IUser::class),
			register: new Register(),
			schema: $schema
		);
		$plan->readPolicies();

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args = []): string => vsprintf($text, $args));

		return (new ObjectWritePayload(l10n: $l10n))->build(plan: $plan, json: self::ITEM);
	}//end build()
}//end class

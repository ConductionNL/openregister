<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Handoff
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Handoff;

use OCA\OpenRegister\Service\Handoff\HandoffAggregate;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateStatus;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateChecks;
use OCA\OpenRegister\Service\Handoff\HandoffAnnotationEntry;
use OCA\OpenRegister\Service\Handoff\HandoffAnnotationValidator;
use PHPUnit\Framework\TestCase;

/**
 * An aggregate block is checked at schema save against the source schema's properties.
 */
class HandoffAggregateChecksTest extends TestCase {

	/**
	 * The time-entry schema's properties.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const PROPERTIES = [
		'client'         => ['type' => 'string'],
		'period'         => ['type' => 'string'],
		'status'         => ['type' => 'string'],
		'billed'         => ['type' => 'boolean'],
		'deliveryStatus' => ['type' => 'string'],
	];

	/**
	 * The error codes for one entry.
	 *
	 * @param array<string, mixed> $entry The handoff entry.
	 *
	 * @return list<string>
	 */
	private function codes(array $entry): array {
		$errors = (new HandoffAggregateChecks())->errors(
			entry: new HandoffAnnotationEntry(entry: $entry, index: 0, lifecycleStates: null, properties: self::PROPERTIES)
		);

		return array_column(array: $errors, column_key: 'code');
	}//end codes()

	/**
	 * A block over the schema's own properties is accepted; an entry without one has nothing to check.
	 *
	 * @return void
	 */
	public function testAValidBlockIsAccepted(): void {
		$entry = [
			'aggregate' => [
				'select'      => ['status' => 'approved', 'billed' => false],
				'groupBy'     => ['client', 'period'],
				'statusField' => 'deliveryStatus',
			],
		];

		self::assertSame(expected: [], actual: $this->codes(entry: $entry));
		self::assertSame(expected: [], actual: $this->codes(entry: ['id' => 'to-case']));
	}//end testAValidBlockIsAccepted()

	/**
	 * A malformed block is one error.
	 *
	 * @return void
	 */
	public function testAMalformedBlockIsRejected(): void {
		self::assertSame(expected: ['handoff-bad-aggregate'], actual: $this->codes(entry: ['aggregate' => 'client']));
		self::assertSame(expected: ['handoff-bad-aggregate'], actual: $this->codes(entry: ['aggregate' => ['groupBy' => []]]));
	}//end testAMalformedBlockIsRejected()

	/**
	 * Each property the block names that the schema lacks is its own error.
	 *
	 * @return void
	 */
	public function testAnUnknownPropertyIsRejected(): void {
		$entry = [
			'aggregate' => [
				'select'      => ['approved' => true],
				'groupBy'     => ['client', 'customer'],
				'statusField' => 'syncState',
			],
		];

		self::assertSame(
			expected: ['handoff-bad-aggregate', 'handoff-bad-aggregate', 'handoff-bad-aggregate'],
			actual: $this->codes(entry: $entry)
		);
	}//end testAnUnknownPropertyIsRejected()

	/**
	 * The schema-save validator runs the aggregate checks on every entry.
	 *
	 * @return void
	 */
	public function testTheValidatorRunsTheAggregateChecks(): void {
		$schema = [
			'properties'             => self::PROPERTIES,
			'x-openregister-handoff' => [
				[
					'id'                 => 'time-to-invoice',
					'targetSemanticType' => 'https://openregister.app/ns#Case',
					'trigger'            => 'manual',
					'mapping'            => [],
					'aggregate'          => ['groupBy' => ['customer']],
				],
			],
		];

		$codes = array_column(array: (new HandoffAnnotationValidator())->validate(schema: $schema), column_key: 'code');

		self::assertContains(needle: 'handoff-bad-aggregate', haystack: $codes);
	}//end testTheValidatorRunsTheAggregateChecks()
}//end class

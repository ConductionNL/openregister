<?php

/**
 * Unit tests for ShippedConflictSettlement: an accepted conflict moves the baseline.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

use OCA\OpenRegister\Service\ShippedBaseline\LeafReset;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedBaselineStore;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedConflictSettlement;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedDefinition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The baseline moves to the accepted part; the pending list keeps only the other conflicts, under the record's app.
 */
#[CoversClass(\OCA\OpenRegister\Service\ShippedBaseline\ShippedConflictSettlement::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\LeafReset::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\SchemaPartWriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\ShippedDefinition::class)]
final class ShippedConflictSettlementTest extends TestCase {

	/**
	 * The baselines recorded, by subject.
	 *
	 * @var array<string, ShippedDefinition>
	 */
	private array $recorded = [];

	/**
	 * The pending conflicts recorded, by slug.
	 *
	 * @var array<string, ShippedDefinition>
	 */
	private array $pending = [];

	/**
	 * A store holding this baseline (or none) for the schema `learner`.
	 *
	 * @param array<string, mixed>|null $baseline The stored baseline.
	 *
	 * @return ShippedBaselineStore&MockObject
	 */
	private function store(?array $baseline): ShippedBaselineStore&MockObject {
		$store = $this->createMock(type: ShippedBaselineStore::class);
		$store->method('schemaSubject')->willReturnCallback(static fn (string $slug): string => 'schema:' . $slug);
		$store->method('read')->willReturnCallback(static fn (string $subject): ?array => ($subject === 'schema:learner' ? $baseline : null));
		$store->method('record')->willReturnCallback(
			function (string $subject, ShippedDefinition $shipped): bool {
				$this->recorded[$subject] = $shipped;
				return true;
			}
		);
		$store->method('recordConflicts')->willReturnCallback(
			function (string $slug, ShippedDefinition $conflicts): bool {
				$this->pending[$slug] = $conflicts;
				return true;
			}
		);

		return $store;
	}//end store()

	/**
	 * Moving the baseline sets its leaf to the shipped value, keeps the rest and leaves the pending list alone.
	 *
	 * @return void
	 */
	public function testTheBaselineLeafMovesToTheShippedValue(): void {
		$baseline = [
			'definition' => ['properties' => ['level' => ['type' => 'string'], 'name' => ['type' => 'string']]],
			'app' => 'learniq',
			'appVersion' => '1.4.0',
		];

		(new ShippedConflictSettlement(baselines: $this->store(baseline: $baseline)))->moveBaseline(
			slug: 'learner',
			leaf: new LeafReset(segments: ['properties', 'level'], to: ['type' => 'integer'])
		);

		$moved = $this->recorded['schema:learner'];
		$this->assertSame(expected: ['type' => 'integer'], actual: $moved->definition['properties']['level']);
		$this->assertSame(expected: ['type' => 'string'], actual: $moved->definition['properties']['name']);
		$this->assertSame(expected: 'learniq', actual: $moved->app);
		$this->assertSame(expected: '1.4.0', actual: $moved->appVersion);
		$this->assertSame(expected: [], actual: $this->pending);
	}//end testTheBaselineLeafMovesToTheShippedValue()

	/**
	 * A schema without a baseline records nothing.
	 *
	 * @return void
	 */
	public function testWithoutABaselineNothingIsRecorded(): void {
		(new ShippedConflictSettlement(baselines: $this->store(baseline: null)))->moveBaseline(
			slug: 'learner',
			leaf: new LeafReset(segments: ['properties', 'level'], to: null)
		);

		$this->assertSame(expected: [], actual: $this->recorded);
		$this->assertSame(expected: [], actual: $this->pending);
	}//end testWithoutABaselineNothingIsRecorded()
}//end class

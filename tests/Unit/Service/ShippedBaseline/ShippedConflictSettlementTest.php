<?php

/**
 * Unit tests for ShippedConflictSettlement: an accepted conflict moves the baseline and leaves the pending list.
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
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\PendingConflictRecord::class)]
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
		$store = $this->createMock(originalClassName: ShippedBaselineStore::class);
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
	 * Settling moves the baseline's leaf to the shipped value and keeps the other conflicts pending.
	 *
	 * @return void
	 */
	public function testTheBaselineMovesAndTheOtherConflictsStayPending(): void {
		$baseline = [
			'definition' => ['properties' => ['level' => ['type' => 'string'], 'name' => ['type' => 'string']]],
			'app' => 'learniq',
			'appVersion' => '1.4.0',
		];
		$other    = ['path' => 'properties.name', 'shipped' => ['type' => 'string']];

		(new ShippedConflictSettlement(baselines: $this->store(baseline: $baseline)))->settle(
			slug: 'learner',
			record: ['app' => 'learniq', 'appVersion' => '1.5.0'],
			remaining: [$other],
			leaf: new LeafReset(segments: ['properties', 'level'], to: ['type' => 'integer'])
		);

		$moved = $this->recorded['schema:learner'];
		$this->assertSame(expected: ['type' => 'integer'], actual: $moved->definition['properties']['level']);
		$this->assertSame(expected: ['type' => 'string'], actual: $moved->definition['properties']['name']);
		$this->assertSame(expected: 'learniq', actual: $moved->app);
		$this->assertSame(expected: '1.4.0', actual: $moved->appVersion);

		$kept = $this->pending['learner'];
		$this->assertSame(expected: ['conflicts' => [$other]], actual: $kept->definition);
		$this->assertSame(expected: '1.5.0', actual: $kept->appVersion);
	}//end testTheBaselineMovesAndTheOtherConflictsStayPending()

	/**
	 * A schema without a baseline records no baseline, and still drops the accepted conflict.
	 *
	 * @return void
	 */
	public function testWithoutABaselineOnlyThePendingListChanges(): void {
		(new ShippedConflictSettlement(baselines: $this->store(baseline: null)))->settle(
			slug: 'learner',
			record: ['app' => 'learniq', 'appVersion' => '1.5.0'],
			remaining: [],
			leaf: new LeafReset(segments: ['properties', 'level'], to: null)
		);

		$this->assertSame(expected: [], actual: $this->recorded);
		$this->assertSame(expected: ['conflicts' => []], actual: $this->pending['learner']->definition);
		$this->assertSame(expected: 'learniq', actual: $this->pending['learner']->app);
	}//end testWithoutABaselineOnlyThePendingListChanges()
}//end class

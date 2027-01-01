<?php

/**
 * Direct tests for CalculationRematerialiser::recomputeQueued.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Service\Calculation\CalculationRematerialiser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The queued job's argument: register and schema slugs, ids or filters, and a dry-run flag that only a real true sets.
 *
 * Over RecomputeFixture's four cases: a, b and c stale, d current; a and b are type x, c type y.
 */
#[CoversClass(\OCA\OpenRegister\Service\Calculation\CalculationRematerialiser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\RecomputeSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\RecomputeResult::class)]
#[UsesClass(\OCA\OpenRegister\Command\RematerialiseRun::class)]
#[UsesClass(\OCA\OpenRegister\Command\Support\RematerialiseEvaluation::class)]
#[UsesClass(\OCA\OpenRegister\Command\Support\RematerialiseStorage::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\CalculationPayload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaRefInRegister::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class CalculationRematerialiserRecomputeQueuedDirectTest extends TestCase {

	/**
	 * The rematerialiser over a fixture.
	 *
	 * @param RecomputeFixture $fixture The fixture.
	 *
	 * @return CalculationRematerialiser
	 */
	private function rematerialiser(RecomputeFixture $fixture): CalculationRematerialiser {
		[$storage, $evaluation, $types] = $fixture->wiring(test: $this);
		return new CalculationRematerialiser(storage: $storage, evaluation: $evaluation, types: $types);
	}//end rematerialiser()

	/**
	 * Ids in the argument select their objects and the stale one is written; the counts come back as an array.
	 *
	 * @return void
	 */
	public function testIdsAreRecomputedAndWritten(): void {
		$fixture = RecomputeFixture::fourCases();

		$result = $this->rematerialiser(fixture: $fixture)->recomputeQueued(argument: ['register' => 'cases', 'schema' => 'case', 'ids' => ['a', 'd']]);

		$this->assertSame(['touched' => 1, 'unchanged' => 1, 'failed' => []], $result);
		$this->assertSame(['a'], $fixture->saved);
		$this->assertSame('ALPHA', $fixture->rows['a']['label']);
	}//end testIdsAreRecomputedAndWritten()

	/**
	 * Filters in the argument select what the object list would show for them.
	 *
	 * @return void
	 */
	public function testFiltersSelectTheMatchingObjects(): void {
		$fixture = RecomputeFixture::fourCases();

		$result = $this->rematerialiser(fixture: $fixture)->recomputeQueued(argument: ['register' => 'cases', 'schema' => 'case', 'filters' => ['type' => 'x']]);

		$this->assertSame(['touched' => 2, 'unchanged' => 1, 'failed' => []], $result);
		$this->assertSame(['a', 'b'], $fixture->saved);
	}//end testFiltersSelectTheMatchingObjects()

	/**
	 * A dry run counts what it would touch and writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-computed-fields-are-re-derived-on-demand-over-a-selection-req-rrd-001
	 */
	public function testADryRunCountsAndWritesNothing(): void {
		$fixture = RecomputeFixture::fourCases();

		$result = $this->rematerialiser(fixture: $fixture)->recomputeQueued(argument: ['register' => 'cases', 'schema' => 'case', 'ids' => ['a', 'd'], 'dryRun' => true]);

		$this->assertSame(['touched' => 1, 'unchanged' => 1, 'failed' => []], $result);
		$this->assertSame([], $fixture->saved);
		$this->assertSame('old', $fixture->rows['a']['label'], 'a keeps its stale value.');
	}//end testADryRunCountsAndWritesNothing()

	/**
	 * Only a real true is a dry run: a truthy string or number in the stored argument still writes.
	 *
	 * @return void
	 */
	public function testOnlyARealTrueIsADryRun(): void {
		foreach (['true', 1, '1'] as $flag) {
			$fixture = RecomputeFixture::fourCases();

			$this->rematerialiser(fixture: $fixture)->recomputeQueued(argument: ['register' => 'cases', 'schema' => 'case', 'ids' => ['a'], 'dryRun' => $flag]);

			$this->assertSame(['a'], $fixture->saved, 'dryRun '.var_export($flag, true).' writes.');
		}
	}//end testOnlyARealTrueIsADryRun()
}//end class

<?php

/**
 * Tests of the shared scan lenses: drafts and preserved objects of a list with no query.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\ScanListLenses;
use OCA\OpenRegister\Db\MagicMapper\ScanPredicate;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\TestCase;

/**
 * Pins the draft lens for a missing status column, an anonymous caller, a caller whose id is empty
 * and a named caller, and the preserved lens on and off the preservation regime.
 *
 * Moved from AggregationRunnerNativePredicateTest with the lenses themselves.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanListLensesTest extends TestCase {

	/**
	 * The lens predicates of a postgres table for one caller.
	 *
	 * @param array{owner: string|null, missing: list<string>} $caller  The caller's id and the table's missing columns.
	 * @param Schema|null                                        $schema The schema, a plain one when null.
	 *
	 * @return array<int, ScanPredicate>
	 */
	private function predicates(array $caller, ?Schema $schema = null): array {
		$healer = $this->createMock(MagicMetadataColumnHealer::class);
		$healer->method('missingFor')->with('register_1_schema_2')->willReturn($caller['missing']);

		return (new ScanListLenses(healer: $healer, owner: $caller['owner']))->predicates(
			schema: ($schema ?? new Schema()),
			table: new ScanTable(name: 'register_1_schema_2', platform: 'postgres')
		);
	}

	/**
	 * A schema that offers the preservation regime.
	 *
	 * @return Schema
	 */
	private function preservingSchema(): Schema {
		$schema = new Schema();
		$schema->setConfiguration([Schema::PRESERVE_ANNOTATION => ['enabled' => true]]);

		return $schema;
	}

	public function testNoDraftPredicateWithoutAStatusColumn(): void {
		$this->assertSame([], $this->predicates(caller: ['owner' => 'alice', 'missing' => ['_status']]));
	}

	public function testAnAnonymousAndAnEmptyCallerSeeNoDraftsAndBindNothing(): void {
		[$anonymous] = $this->predicates(caller: ['owner' => null, 'missing' => []]);
		[$empty]     = $this->predicates(caller: ['owner' => '', 'missing' => []]);

		$this->assertNotSame('', $anonymous->sql);
		$this->assertStringNotContainsString('?', $anonymous->sql);
		$this->assertSame([], $anonymous->bindings);
		$this->assertSame($anonymous->sql, $empty->sql);
		$this->assertSame([], $empty->bindings);
	}

	public function testANamedCallerAlsoSeesTheirOwnDraftsThroughOneBinding(): void {
		[$named]     = $this->predicates(caller: ['owner' => 'alice', 'missing' => []]);
		[$anonymous] = $this->predicates(caller: ['owner' => null, 'missing' => []]);

		$this->assertSame('(' . $anonymous->sql . ' OR _owner = ?)', $named->sql);
		$this->assertSame(['alice'], $named->bindings);
	}

	public function testAPlainSchemaGetsNoPreservedPredicate(): void {
		$this->assertCount(1, $this->predicates(caller: ['owner' => null, 'missing' => []]));
	}

	public function testAPreservingSchemaKeepsPreservedObjectsOutAfterTheDraftLens(): void {
		$predicates = $this->predicates(caller: ['owner' => null, 'missing' => []], schema: $this->preservingSchema());

		$this->assertCount(2, $predicates);
		$this->assertStringContainsString('_status', $predicates[0]->sql);
		$this->assertStringStartsWith('COALESCE(LOWER(', $predicates[1]->sql);
		$this->assertStringContainsString('_tmlo', $predicates[1]->sql);
		$this->assertStringContainsString('NOT IN (', $predicates[1]->sql);
		$this->assertSame([], $predicates[1]->bindings);
	}

	public function testAPreservingSchemaWithoutTheColumnGetsNoPreservedPredicate(): void {
		$predicates = $this->predicates(caller: ['owner' => null, 'missing' => ['_tmlo']], schema: $this->preservingSchema());

		$this->assertCount(1, $predicates);
		$this->assertStringNotContainsString('_tmlo', $predicates[0]->sql);
	}
}

<?php

/**
 * Tests of PlanSources and PlanSetSources: the node under the wrapping nodes of a plan.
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

use OCA\OpenRegister\Db\MagicMapper\CompiledScan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\Plan\Values;
use OCA\OpenRegister\Db\MagicMapper\PlanSetSources;
use OCA\OpenRegister\Db\MagicMapper\PlanSources;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class PlanSourcesTest extends TestCase {

	private static function dialect(): ScanTable {
		return new ScanTable(name: '', platform: 'sqlite');
	}

	private static function scan(): Scan {
		return new Scan(target: new ScanTarget(register: 'r', schema: 's'), alias: 'z');
	}

	public function testAScanGoesThroughTheScanCompiler(): void {
		$compiled = new CompiledScan(sql: '(SELECT 1) AS "z"', bindings: ['A']);
		$seen     = [];
		$sources  = new PlanSources(
			compileScan: static function (Scan $scan) use ($compiled, &$seen): CompiledScan {
				$seen[] = $scan->alias;
				return $compiled;
			},
			compose: static fn (PlanNode $plan): ?CompiledScan => null,
			column: static fn (ColumnRef $ref): string => $ref->name(),
			dialect: self::dialect()
		);

		$this->assertSame($compiled, $sources->source(node: self::scan()));
		$this->assertSame(['z'], $seen);
	}

	public function testAScanWhoseRulesCannotBeExpressedCompilesToNothing(): void {
		$sources = new PlanSources(
			compileScan: static fn (Scan $scan): ?CompiledScan => null,
			compose: static fn (PlanNode $plan): ?CompiledScan => null,
			column: static fn (ColumnRef $ref): string => $ref->name(),
			dialect: self::dialect()
		);

		$this->assertNull($sources->source(node: self::scan()));
	}

	public function testInlineRowsAreASetSource(): void {
		$sets     = new PlanSetSources(compose: static fn (PlanNode $plan): ?CompiledScan => null, dialect: self::dialect());
		$compiled = $sets->compile(node: new Values(['s'], [['x']], 'v'));

		$this->assertNotNull($compiled);
		$this->assertStringEndsWith('AS "v"', $compiled->sql);
		$this->assertContains('x', $compiled->bindings);
	}

	public function testANodeThatIsNotASetSourceIsRefused(): void {
		$sets = new PlanSetSources(compose: static fn (PlanNode $plan): ?CompiledScan => null, dialect: self::dialect());

		$this->expectException(InvalidPlan::class);
		$this->expectExceptionMessage('does not compose a Scan node yet');
		$sets->compile(node: self::scan());
	}
}

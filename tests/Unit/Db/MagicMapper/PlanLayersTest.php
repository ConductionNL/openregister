<?php

/**
 * Tests of PlanLayers: the wrapping nodes of a plan, peeled off its source.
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

use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Distinct;
use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\Plan\Slice;
use OCA\OpenRegister\Db\MagicMapper\Plan\Sort;
use OCA\OpenRegister\Db\MagicMapper\PlanLayers;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class PlanLayersTest extends TestCase {

	private static function scan(): Scan {
		return new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z');
	}

	public function testABareScanHasNoLayers(): void {
		$scan   = self::scan();
		$layers = new PlanLayers(plan: $scan);

		$this->assertSame($scan, $layers->source);
		$this->assertNull($layers->slice);
		$this->assertFalse($layers->distinct);
		$this->assertNull($layers->project);
		$this->assertNull($layers->sort);
		$this->assertNull($layers->filter);
	}

	public function testEveryLayerIsPeeledInOrder(): void {
		$scan    = self::scan();
		$filter  = new Filter(input: $scan, condition: ['z.title' => 'a']);
		$sort    = new Sort(input: $filter, keys: [[new ColumnRef('z', 'title'), false]]);
		$project = new Project(input: $sort, columns: [new ColumnRef('z', 'title')]);
		$slice   = new Slice(input: new Distinct(input: $project));
		$layers  = new PlanLayers(plan: $slice);

		$this->assertSame($slice, $layers->slice);
		$this->assertTrue($layers->distinct);
		$this->assertSame($project, $layers->project);
		$this->assertSame($sort, $layers->sort);
		$this->assertSame($filter, $layers->filter);
		$this->assertSame($scan, $layers->source);
	}

	public function testALayerOutOfOrderStaysInTheSource(): void {
		$sort   = new Sort(input: self::scan(), keys: [[new ColumnRef('z', 'title'), false]]);
		$slice  = new Slice(input: $sort);
		$filter = new Filter(input: $slice, condition: ['z.title' => 'a']);
		$layers = new PlanLayers(plan: $filter);

		$this->assertSame($filter, $layers->filter);
		$this->assertSame($slice, $layers->source);
		$this->assertNull($layers->slice);
		$this->assertNull($layers->sort);
	}
}

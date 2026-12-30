<?php

/**
 * Tests of the magic query plan tree and the checks it makes before it compiles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Plan
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Plan;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Distinct;
use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Join;
use OCA\OpenRegister\Db\MagicMapper\Plan\JoinSides;
use OCA\OpenRegister\Db\MagicMapper\Plan\LeftJoin;
use OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Minus;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\Plan\Slice;
use OCA\OpenRegister\Db\MagicMapper\Plan\SliceBounds;
use OCA\OpenRegister\Db\MagicMapper\Plan\Sort;
use OCA\OpenRegister\Db\MagicMapper\Plan\Union;
use OCA\OpenRegister\Db\MagicMapper\Plan\Values;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the plan tree of REQ-SEA-003 and the checks MagicQueryPlan makes before the executor compiles it.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Scan::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Slice::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Values::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\Plan\JoinSides::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\Plan\SliceBounds::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Distinct::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Filter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Join::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\LeftJoin::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Minus::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Project::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Sort::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Union::class)]
final class MagicQueryPlanTest extends TestCase {

	/**
	 * The plan of the join scenario: pand joined to adres, left-joined to vergunning, with every node above it.
	 *
	 * @return void
	 */
	public function testTheJoinScenarioBuildsAndListsItsScansLeftToRight(): void {
		$pand = new Scan(new ScanTarget('bag', 'pand'), 'pand');
		$adres = new Scan(new ScanTarget('bag', 'adres'), 'adres');
		$vergunning = new Scan(new ScanTarget('vergunningen', 'vergunning'), 'vergunning');
		$joined = new Join(new JoinSides($pand, $adres), [[new ColumnRef('pand', 'heeftAdres'), new ColumnRef('adres', '_uuid')]]);
		$optional = new LeftJoin(new JoinSides($joined, $vergunning), [[new ColumnRef('pand', '_uuid'), new ColumnRef('vergunning', 'betreftPand')]]);
		$root = new Slice(
			new Sort(
				new Distinct(new Project(new Filter($optional, ['pand.bouwjaar' => ['$gt' => 1900]]), [new ColumnRef('pand', '_uuid')])),
				[[new ColumnRef('pand', '_uuid'), false]]
			),
			new SliceBounds(0, 10)
		);

		$plan = new MagicQueryPlan($root);

		$this->assertSame(['pand', 'adres', 'vergunning'], array_map(static fn (Scan $scan): string => $scan->alias, $plan->scans()));
		$this->assertSame('vergunningen', $plan->scans()[2]->register);
		$this->assertSame([$joined, $vergunning], $optional->children());
	}//end testTheJoinScenarioBuildsAndListsItsScansLeftToRight()

	/**
	 * A union and inline rows are valid leaves and branches.
	 *
	 * @return void
	 */
	public function testUnionAndValuesBuild(): void {
		$plan = new MagicQueryPlan(new Union(new Scan(new ScanTarget('bag', 'pand'), 'a'), new Values(['s'], [['x'], [null]])));

		$this->assertCount(1, $plan->scans());
	}//end testUnionAndValuesBuild()

	/**
	 * The same alias twice is refused, wherever the second one sits.
	 *
	 * @return void
	 */
	public function testAnAliasUsedTwiceIsRefused(): void {
		$this->expectException(InvalidPlan::class);
		$this->expectExceptionMessage('pand is used twice');

		new MagicQueryPlan(new Union(new Scan(new ScanTarget('bag', 'pand'), 'pand'), new Distinct(new Scan(new ScanTarget('bag', 'pand'), 'pand'))));
	}//end testAnAliasUsedTwiceIsRefused()

	/**
	 * A join pair that names the right scan first is refused.
	 *
	 * @return void
	 */
	public function testAJoinPairOnTheWrongSidesIsRefused(): void {
		$this->expectException(InvalidPlan::class);
		$this->expectExceptionMessage('adres._uuid = pand.heeftAdres');

		$wrongWay = [[new ColumnRef('adres', '_uuid'), new ColumnRef('pand', 'heeftAdres')]];
		$sides = new JoinSides(new Scan(new ScanTarget('bag', 'pand'), 'pand'), new Scan(new ScanTarget('bag', 'adres'), 'adres'));
		new MagicQueryPlan(new Join($sides, $wrongWay));
	}//end testAJoinPairOnTheWrongSidesIsRefused()

	/**
	 * A minus pair that names a scan outside the plan is refused.
	 *
	 * @return void
	 */
	public function testAMinusPairNamingAnUnknownScanIsRefused(): void {
		$this->expectException(InvalidPlan::class);

		new MagicQueryPlan(
			new Minus(
				new JoinSides(new Scan(new ScanTarget('bag', 'pand'), 'a'), new Scan(new ScanTarget('bag', 'pand'), 'b')),
				[[new ColumnRef('a', '_uuid'), new ColumnRef('c', '_uuid')]]
			)
		);
	}//end testAMinusPairNamingAnUnknownScanIsRefused()

	/**
	 * Malformed nodes are refused when they are built.
	 *
	 * @return void
	 */
	public function testMalformedNodesAreRefused(): void {
		$refused = 0;
		$builders = [
			static fn () => new Scan(new ScanTarget('bag', 'pand'), ''),
			static fn () => new ScanTarget('', 'pand'),
			static fn () => new ColumnRef('a', ''),
			static fn () => new SliceBounds(-1),
			static fn () => new SliceBounds(0, -5),
			static fn () => new Values(['s', 'o'], [['x']]),
		];
		foreach ($builders as $build) {
			try {
				$build();
			} catch (InvalidPlan) {
				$refused++;
			}
		}

		$this->assertSame(count($builders), $refused);
	}//end testMalformedNodesAreRefused()
}//end class

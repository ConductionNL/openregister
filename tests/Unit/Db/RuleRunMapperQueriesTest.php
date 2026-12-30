<?php

/**
 * RuleRunMapper's run list, recent runs and run count, on a migrated in-memory SQLite table.
 *
 * A rule's runs are read newest first (id breaks a tie), paged within
 * 1..MAX_LIMIT, narrowed by verdict and period; the count reads the same
 * selection without the page; the recent feed reads every rule's runs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\RuleRun;
use OCA\OpenRegister\Db\RuleRunFilter;
use OCA\OpenRegister\Db\RuleRunMapper;
use OCA\OpenRegister\Db\RuleRunSelection;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\RuleRunMapper::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\RuleRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\RuleRunFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\RuleRunSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class RuleRunMapperQueriesTest extends TestCase {

	private const TABLE = 'openregister_rule_runs';

	/**
	 * The migrated in-memory database.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	/**
	 * The mapper under test.
	 *
	 * @var RuleRunMapper
	 */
	private RuleRunMapper $mapper;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(test: $this, tables: [self::TABLE]);
		$this->mapper   = new RuleRunMapper($this->database->idbConnection());

		$rows = [
			[1, 'rule-a', 'pass', '2026-12-01 09:00:00'],
			[2, 'rule-a', 'fail', '2026-12-02 09:00:00'],
			[3, 'rule-b', 'pass', '2026-12-03 09:00:00'],
			[4, 'rule-a', 'pass', '2026-12-04 09:00:00'],
			[5, 'rule-a', 'fail', '2026-12-04 09:00:00'],
			[6, 'rule-b', 'fail', '2026-11-20 09:00:00'],
		];
		foreach ($rows as [$id, $rule, $verdict, $created]) {
			$this->database->insert(
				self::TABLE,
				['id' => $id, 'rule_id' => $rule, 'schema_slug' => 'zaak', 'verdict' => $verdict, 'created' => $created]
			);
		}
	}//end setUp()

	private static function ids(array $runs): array {
		return array_map(static fn (RuleRun $run): int => (int) $run->getId(), $runs);
	}//end ids()

	public function testARulesRunsAreReadNewestFirstWithTheIdBreakingATie(): void {
		$runs = $this->mapper->findRuns(new RuleRunSelection('rule-a'), new ListQuery(limit: 10));

		$this->assertSame([5, 4, 2, 1], self::ids($runs));
	}//end testARulesRunsAreReadNewestFirstWithTheIdBreakingATie()

	public function testThePageIsAppliedAndClampedToAtLeastOne(): void {
		$this->assertSame([4, 2], self::ids($this->mapper->findRuns(new RuleRunSelection('rule-a'), new ListQuery(limit: 2, offset: 1))));
		$this->assertSame([5], self::ids($this->mapper->findRuns(new RuleRunSelection('rule-a'), new ListQuery(limit: 0, offset: -3))));
	}//end testThePageIsAppliedAndClampedToAtLeastOne()

	public function testTheFilterNarrowsByVerdictAndPeriod(): void {
		$filter = new RuleRunFilter(verdict: 'fail', since: new DateTime('2026-12-02 09:00:00'), until: new DateTime('2026-12-03 23:59:59'));

		$runs = $this->mapper->findRuns(new RuleRunSelection('rule-a', $filter), new ListQuery(limit: 10));

		$this->assertSame([2], self::ids($runs), 'run 5 fails too but after the period; run 1 passes');
	}//end testTheFilterNarrowsByVerdictAndPeriod()

	public function testCountRunsCountsTheSelectionWithoutPaging(): void {
		$this->assertSame(4, $this->mapper->countRuns(new RuleRunSelection('rule-a')));
		$this->assertSame(2, $this->mapper->countRuns(new RuleRunSelection('rule-a', new RuleRunFilter(verdict: 'fail'))));
		$this->assertSame(0, $this->mapper->countRuns(new RuleRunSelection('rule-x')));
	}//end testCountRunsCountsTheSelectionWithoutPaging()

	public function testRecentRunsCoverEveryRuleSinceTheMomentNewestFirst(): void {
		$this->assertSame([5, 4, 3, 2, 1, 6], self::ids($this->mapper->findRecent()));
		$this->assertSame([5, 4, 3], self::ids($this->mapper->findRecent(new DateTime('2026-12-03 00:00:00'))));
		$this->assertSame([5, 4], self::ids($this->mapper->findRecent(null, 2)));
	}//end testRecentRunsCoverEveryRuleSinceTheMomentNewestFirst()
}//end class

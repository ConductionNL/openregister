<?php

/**
 * PlanExecutor publication-window test: a `$now` read rule, run with a clock on SQLite.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeResolverInterface;
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\PlanExecutor;
use OCA\OpenRegister\Db\MagicMapper\RbacMatchSql;
use OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect;
use OCA\OpenRegister\Db\MagicMapper\ResolvedScan;
use OCA\OpenRegister\Db\MagicMapper\ScanAccess;
use OCA\OpenRegister\Db\MagicMapper\ScanCompiler;
use OCA\OpenRegister\Db\MagicMapper\ScanListLenses;
use OCA\OpenRegister\Db\MagicMapper\ScanRules;
use OCA\OpenRegister\Db\MagicMapper\ScanSubject;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\ConditionUserResolvers;
use OCA\OpenRegister\Service\OperatorEvaluator;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;
use OCP\IUserSession;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Story scenario "Publication window applies", on a one-scan plan: an anonymous reader of
 * `besluiten` under `{"publicatieDatum": {"$lte": "$now"}}` does not see a besluit dated next
 * week, and sees it once its date has passed.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\PlanExecutor::class)]
#[CoversClass(\OCA\OpenRegister\Service\ConditionMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Project::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Scan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ResolvedScan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanCompiler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanListLenses::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanSubject::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanTable::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConditionUserResolvers::class)]
final class PlanExecutorPublicationWindowTest extends TestCase {

	/**
	 * The besluit ids an anonymous reader gets when the clock reads `$time`.
	 *
	 * @param string $time The clock's time.
	 *
	 * @return list<string> The ids, sorted.
	 */
	private function visibleAt(string $time): array {
		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('getDateTime')->willReturn(new DateTime($time));
		$container = $this->createMock(ContainerInterface::class);
		$db        = $this->createMock(IDBConnection::class);
		$db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_SQLITE);
		$container->method('get')->willReturn($db);

		$matcher = new ConditionMatcher(
			new ConditionUserResolvers($this->createMock(IUserSession::class)),
			$container,
			new \OCA\OpenRegister\Service\ConditionComparison($this->createMock(OperatorEvaluator::class), $clock),
			new NullLogger()
		);
		$rule    = (new RbacMatchSql($matcher, new RbacSqlDialect($container, new NullLogger())))->matchConditions(
			['publicatieDatum' => ['$lte' => '$now']]
		);

		$healer = $this->createMock(MagicMetadataColumnHealer::class);
		$healer->method('missingFor')->willReturn([]);
		$table = new ScanTable(name: 'besluit_table', platform: 'sqlite');
		$pdo   = new PDO('sqlite::memory:');
		$pdo->exec(
			'CREATE TABLE besluit_table (id TEXT, publicatie_datum TEXT, _organisation TEXT, _deleted TEXT, _archived TEXT, _status TEXT, _owner TEXT)'
		);
		$insert = $pdo->prepare('INSERT INTO besluit_table VALUES (?, ?, NULL, NULL, NULL, NULL, NULL)');
		$insert->execute(['published', '2026-12-01 00:00:00']);
		$insert->execute(['next-week', '2027-01-02 00:00:00']);

		$executor = new PlanExecutor(
			resolve: static fn (Scan $scan): ResolvedScan => new ResolvedScan(
				subject: new ScanSubject(schema: ReadableScanColumns::schema('id', 'publicatieDatum'), table: $table),
				access: new ScanAccess(organisationScope: ['mode' => OrganisationScopeResolverInterface::SCOPE_ALL, 'uuids' => []], rowPredicate: $rule)
			),
			compiler: new ScanCompiler(
				rules: new ScanRules(lenses: new ScanListLenses(healer: $healer, owner: null)),
				columns: ReadableScanColumns::of(['id', 'publicatie_datum', '_organisation', '_deleted', '_archived', '_status', '_owner'])
			),
			dialect: $table,
			run: static function (string $sql, array $bindings) use ($pdo): array {
				$statement = $pdo->prepare(str_replace('*PREFIX*', '', $sql));
				$statement->execute($bindings);

				return $statement->fetchAll(PDO::FETCH_COLUMN);
			}
		);
		$plan     = new MagicQueryPlan(
			new Project(input: new Scan(target: new ScanTarget(register: 'woo', schema: 'besluiten'), alias: 's'), columns: [new ColumnRef('s', 'id')])
		);
		$ids      = $executor->execute($plan);
		sort($ids);

		return $ids;
	}

	/**
	 * The besluit dated next week is absent now, and present after its date passes.
	 *
	 * @return void
	 */
	public function testABesluitAppearsOnlyAfterItsPublicationDate(): void {
		$this->assertSame(['published'], $this->visibleAt('2026-12-26 12:00:00'));
		$this->assertSame(['next-week', 'published'], $this->visibleAt('2027-01-03 12:00:00'));
	}
}

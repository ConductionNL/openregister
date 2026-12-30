<?php

/**
 * Direct tests for the archival methods no other unit test called by name.
 *
 * The anonymisation targets' prepare() (the dry pass that reads before any
 * target writes), the audit trail target's actEntry() and
 * DestructionListConflictRefresh::refresh() were only reached through
 * AnonymisationRun or not at all. These tests call each one directly and pin
 * what it reads, what it must not write and what it answers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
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

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditDiffStoreInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectPropertyHistoryInterface;
use OCA\OpenRegister\Service\Archival\AnonymisationAuthority;
use OCA\OpenRegister\Service\Archival\AnonymisationPlan;
use OCA\OpenRegister\Service\Archival\AnonymisedPayload;
use OCA\OpenRegister\Service\Archival\AuditDiffRedactionTarget;
use OCA\OpenRegister\Service\Archival\AuditTrailAnonymisationTarget;
use OCA\OpenRegister\Service\Archival\ContentIndexAnonymisationTarget;
use OCA\OpenRegister\Service\Archival\DestructionListConflictRefresh;
use OCA\OpenRegister\Service\Archival\DestructionListLinkConflicts;
use OCA\OpenRegister\Service\Archival\StateHistoryAnonymisationTarget;
use OCA\OpenRegister\Service\Archival\VectorAnonymisationTarget;
use OCA\OpenRegister\Service\Audit\AuditResealInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * prepare(), actEntry() and refresh() called by name.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ContentIndexAnonymisationTarget::class)]
#[CoversClass(StateHistoryAnonymisationTarget::class)]
#[CoversClass(VectorAnonymisationTarget::class)]
#[CoversClass(AuditTrailAnonymisationTarget::class)]
#[CoversClass(DestructionListConflictRefresh::class)]
#[UsesClass(AnonymisationPlan::class)]
#[UsesClass(AnonymisedPayload::class)]
#[UsesClass(AnonymisationAuthority::class)]
#[UsesClass(AuditDiffRedactionTarget::class)]
#[UsesClass(AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class ArchivalTargetsDirectTest extends TestCase {

	private const UUID = 'c0ffee00-0000-4000-8000-000000000042';

	private function plan(array $before = ['name' => 'Jan Jansen', 'status' => 'open'], array $changed = ['name']): AnonymisationPlan {
		$after = $before;
		foreach ($changed as $property) {
			$after[$property] = 'hash-' . $property;
		}

		return new AnonymisationPlan(
			self::UUID,
			'persoonsgegevens',
			new AnonymisedPayload($before, $after, $changed, array_values(array_diff(array_keys($before), $changed))),
			'salt-fp-1'
		);
	}//end plan()

	public function testContentIndexPrepareOnlyLooksUpTheObjectsChunks(): void {
		$chunks = $this->createMock(ChunkMapperInterface::class);
		$chunks->expects($this->once())->method('findByObjectUuid')->with(self::UUID)->willReturn([]);
		$chunks->expects($this->never())->method('deleteByObjectUuid');
		$chunks->expects($this->never())->method('findBySource');
		$chunks->expects($this->never())->method('deleteBySource');

		(new ContentIndexAnonymisationTarget($chunks))->prepare($this->plan());
	}//end testContentIndexPrepareOnlyLooksUpTheObjectsChunks()

	public function testStateHistoryPrepareCountsTheChangedPropertiesAndDeletesNothing(): void {
		$history = $this->createMock(ObjectPropertyHistoryInterface::class);
		$history->expects($this->once())->method('countForObjectProperties')->with(self::UUID, ['name', 'email'])->willReturn(3);
		$history->expects($this->never())->method('deleteForObjectProperties');

		$plan = $this->plan(['name' => 'Jan Jansen', 'email' => 'jan@example.org', 'status' => 'open'], ['name', 'email']);
		(new StateHistoryAnonymisationTarget($history))->prepare($plan);
	}//end testStateHistoryPrepareCountsTheChangedPropertiesAndDeletesNothing()

	/**
	 * A query builder double that records what prepare() asked for.
	 *
	 * @param array<string, mixed> $seen Filled with the calls of interest.
	 *
	 * @return IDBConnection The connection handing out that builder.
	 */
	private function vectorDb(array &$seen): IDBConnection {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static function (string $column, mixed $value) use (&$seen): string {
			$seen['eq'] = [$column, $value];
			return 'eq';
		});
		$expr->method('in')->willReturnCallback(static function (string $column, mixed $value) use (&$seen): string {
			$seen['in'] = [$column, $value];
			return 'in';
		});
		$func = $this->createMock(IFunctionBuilder::class);
		$func->method('count')->willReturn($this->createMock(IQueryFunction::class));
		$result = $this->createMock(IResult::class);
		$result->expects($this->once())->method('fetchOne')->willReturn(2);
		$result->expects($this->once())->method('closeCursor');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('func')->willReturn($func);
		$qb->method('createNamedParameter')->willReturnCallback(static fn (mixed $value): mixed => $value);
		$qb->method('select')->willReturnCallback(static function () use (&$seen, &$qb): IQueryBuilder {
			$seen['select'] = true;
			return $qb;
		});
		$qb->method('from')->willReturnCallback(static function (string $table) use (&$seen, &$qb): IQueryBuilder {
			$seen['from'] = $table;
			return $qb;
		});
		$qb->method('where')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->expects($this->never())->method('delete');
		$qb->expects($this->never())->method('executeStatement');
		$qb->expects($this->once())->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		return $db;
	}//end vectorDb()

	public function testVectorPrepareCountsByUuidAndIdWithoutDeleting(): void {
		$seen = [];
		(new VectorAnonymisationTarget($this->vectorDb($seen), 42))->prepare($this->plan());

		$this->assertTrue($seen['select'] ?? false);
		$this->assertSame('openregister_vectors', $seen['from'] ?? null);
		$this->assertSame(['entity_type', 'object'], $seen['eq'] ?? null);
		$this->assertSame(['entity_id', [self::UUID, '42']], $seen['in'] ?? null);
	}//end testVectorPrepareCountsByUuidAndIdWithoutDeleting()

	public function testVectorPrepareWithoutAnObjectIdMatchesTheUuidAlone(): void {
		$seen = [];
		(new VectorAnonymisationTarget($this->vectorDb($seen)))->prepare($this->plan());

		$this->assertSame(['entity_id', [self::UUID]], $seen['in'] ?? null);
	}//end testVectorPrepareWithoutAnObjectIdMatchesTheUuidAlone()

	private function authority(): AnonymisationAuthority {
		return new AnonymisationAuthority('archivist-1', 'Anna Archief', 'Besluit 2026/14');
	}//end authority()

	public function testAuditPrepareTakesTheChainVerdictFromTheFirstRedactedRowAndWritesNothing(): void {
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->expects($this->once())->method('diffsOfObject')->with(self::UUID)->willReturn([
			5 => ['status' => ['old' => null, 'new' => 'open']],
			7 => ['name' => ['old' => null, 'new' => 'Jan Jansen']],
			9 => ['name' => ['old' => 'Jan Jansen', 'new' => 'J. Jansen']],
		]);
		$store->expects($this->never())->method('rewriteDiff');
		$store->expects($this->never())->method('recordAct');
		$chain = $this->createMock(AuditResealInterface::class);
		$chain->expects($this->once())->method('verifyChain')->with(7)->willReturn(['valid' => true, 'brokenAt' => null, 'checked' => 3]);
		$chain->expects($this->never())->method('resealFrom');

		$target = new AuditTrailAnonymisationTarget($store, $chain, $this->authority(), 42);
		$target->prepare($this->plan());

		$entry = $target->actEntry($this->plan());
		$this->assertSame([7, 9], $entry->getChanged()['anonymisation']['redactedEntries']);
		$this->assertSame(['valid' => true, 'brokenAt' => null], $entry->getChanged()['anonymisation']['chainBeforeRedaction']);
	}//end testAuditPrepareTakesTheChainVerdictFromTheFirstRedactedRowAndWritesNothing()

	public function testAuditPrepareWithNothingToRedactAsksTheChainNothing(): void {
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->method('diffsOfObject')->willReturn([5 => ['status' => ['old' => null, 'new' => 'open']]]);
		$chain = $this->createMock(AuditResealInterface::class);
		$chain->expects($this->never())->method('verifyChain');

		$target = new AuditTrailAnonymisationTarget($store, $chain, $this->authority());
		$target->prepare($this->plan());

		$changed = $target->actEntry($this->plan())->getChanged();
		$this->assertSame([], $changed['anonymisation']['redactedEntries']);
		$this->assertNull($changed['anonymisation']['chainBeforeRedaction']);
	}//end testAuditPrepareWithNothingToRedactAsksTheChainNothing()

	public function testAuditPrepareRefusesARowThatKeepsARemovedValueUnderAnotherProperty(): void {
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->method('diffsOfObject')->willReturn([
			7 => ['name' => ['old' => null, 'new' => 'Jan Jansen'], 'note' => ['old' => null, 'new' => 'gebeld met Jan Jansen']],
		]);
		$chain = $this->createMock(AuditResealInterface::class);
		$chain->expects($this->never())->method('verifyChain');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('audit row 7 would still hold 1 removed value(s)');

		(new AuditTrailAnonymisationTarget($store, $chain, $this->authority()))->prepare($this->plan());
	}//end testAuditPrepareRefusesARowThatKeepsARemovedValueUnderAnotherProperty()

	public function testAuditActEntryRecordsTheActAndItsAuthorityWithoutStoringIt(): void {
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->expects($this->never())->method('recordAct');
		$chain = $this->createMock(AuditResealInterface::class);

		$entry = (new AuditTrailAnonymisationTarget($store, $chain, $this->authority(), 42))->actEntry($this->plan());

		$this->assertSame(AuditTrailAnonymisationTarget::ACTION, $entry->getAction());
		$this->assertSame(self::UUID, $entry->getObjectUuid());
		$this->assertSame(42, $entry->getObject());
		$this->assertSame('archivist-1', $entry->getUser());
		$this->assertSame('Anna Archief', $entry->getUserName());
		$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $entry->getUuid());
		$this->assertNotNull($entry->getCreated());
		$act = $entry->getChanged()['anonymisation'];
		$this->assertSame('Besluit 2026/14', $act['decision']);
		$this->assertSame('persoonsgegevens', $act['profile']);
		$this->assertSame(['name'], $act['properties']);
		$this->assertSame(['status'], $act['kept']);
		$this->assertSame('salt-fp-1', $act['saltFingerprint']);
		$this->assertSame([], $act['redactedEntries']);
		$this->assertNull($act['chainBeforeRedaction']);
		$this->assertStringNotContainsString('Jan Jansen', (string) json_encode($entry->getChanged()));
	}//end testAuditActEntryRecordsTheActAndItsAuthorityWithoutStoringIt()

	public function testAuditActEntryWithoutAnObjectIdLeavesTheObjectUnset(): void {
		$target = new AuditTrailAnonymisationTarget(
			$this->createMock(AuditDiffStoreInterface::class),
			$this->createMock(AuditResealInterface::class),
			$this->authority()
		);

		$this->assertNull($target->actEntry($this->plan())->getObject());
	}//end testAuditActEntryWithoutAnObjectIdLeavesTheObjectUnset()

	private function clock(): ITimeFactory {
		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('now')->willReturn(new DateTimeImmutable('2026-12-06T10:00:00+00:00'));
		return $clock;
	}//end clock()

	public function testRefreshStampsEveryEntryAndCountsTheConflicts(): void {
		$first = new ObjectEntity();
		$first->setUuid('e-1');
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->expects($this->once())->method('findMultiple')->with(['e-1', 'e-2'])->willReturn(['a' => $first]);
		$found     = ['conflicts' => [['uuid' => 'x'], ['uuid' => 'y']], 'truncated' => false];
		$conflicts = $this->createMock(DestructionListLinkConflicts::class);
		$conflicts->expects($this->once())->method('forEntries')->with([$first])->willReturn(['e-1' => $found]);

		$refresh = new DestructionListConflictRefresh($conflicts, $objects, $this->createMock(LoggerInterface::class), $this->clock());
		$result  = $refresh->refresh([
			['uuid' => 'e-1', 'title' => 'Dossier 1'],
			['uuid' => 'e-2', 'title' => 'Dossier 2'],
			['uuid' => 'e-1', 'title' => 'Dossier 1 again'],
		]);

		$this->assertSame('2026-12-06T10:00:00+00:00', $result['checkedAt']);
		$this->assertSame(4, $result['count']);
		$this->assertCount(3, $result['entries']);
		$this->assertSame('Dossier 1', $result['entries'][0]['title']);
		$this->assertSame($found['conflicts'], $result['entries'][0]['linkConflicts']);
		$this->assertFalse($result['entries'][0]['linkConflictsTruncated']);
		$this->assertSame([], $result['entries'][1]['linkConflicts']);
		$this->assertTrue($result['entries'][1]['linkConflictsTruncated']);
		foreach ($result['entries'] as $entry) {
			$this->assertSame('2026-12-06T10:00:00+00:00', $entry['linkConflictsCheckedAt']);
		}
	}//end testRefreshStampsEveryEntryAndCountsTheConflicts()

	public function testRefreshOfEntriesWithoutUuidsReadsNothingAndReportsThemPartial(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->expects($this->never())->method('findMultiple');
		$conflicts = $this->createMock(DestructionListLinkConflicts::class);
		$conflicts->expects($this->never())->method('forEntries');

		$refresh = new DestructionListConflictRefresh($conflicts, $objects, $this->createMock(LoggerInterface::class), $this->clock());
		$result  = $refresh->refresh([['title' => 'no uuid'], ['uuid' => '']]);

		$this->assertSame(0, $result['count']);
		$this->assertTrue($result['entries'][0]['linkConflictsTruncated']);
		$this->assertTrue($result['entries'][1]['linkConflictsTruncated']);
		$this->assertSame([], $refresh->refresh([])['entries']);
	}//end testRefreshOfEntriesWithoutUuidsReadsNothingAndReportsThemPartial()

	public function testRefreshWhenTheRecordsCannotBeReadLogsAndReportsEveryEntryPartial(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findMultiple')->willThrowException(new RuntimeException('database gone'));
		$conflicts = $this->createMock(DestructionListLinkConflicts::class);
		$conflicts->expects($this->never())->method('forEntries');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('database gone'));

		$result = (new DestructionListConflictRefresh($conflicts, $objects, $logger, $this->clock()))->refresh([['uuid' => 'e-1']]);

		$this->assertSame(0, $result['count']);
		$this->assertSame([], $result['entries'][0]['linkConflicts']);
		$this->assertTrue($result['entries'][0]['linkConflictsTruncated']);
	}//end testRefreshWhenTheRecordsCannotBeReadLogsAndReportsEveryEntryPartial()

	public function testRefreshWithoutAClockStampsTheCurrentTime(): void {
		$refresh = new DestructionListConflictRefresh(
			$this->createMock(DestructionListLinkConflicts::class),
			$this->createMock(ObjectReaderInterface::class),
			$this->createMock(LoggerInterface::class)
		);

		$before = time();
		$stamp  = strtotime($refresh->refresh([])['checkedAt']);
		$this->assertGreaterThanOrEqual($before, $stamp);
		$this->assertLessThanOrEqual(time() + 1, $stamp);
	}//end testRefreshWithoutAClockStampsTheCurrentTime()
}//end class

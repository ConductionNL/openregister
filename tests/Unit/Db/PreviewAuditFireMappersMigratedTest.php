<?php

/**
 * The import preview, plan-item audit and timer-fire mappers against their migrated tables.
 *
 * These mappers were only reached through mocked query builders. These tests
 * run their queries as SQL on `openregister_import_previews`,
 * `openregister_case_item_audit` and `openregister_flow_timer_fires`: the
 * actor listing with its state filter and paging, the prune candidates, the
 * append-only refusals, the per-item audit reads, and a rung claimed once.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use InvalidArgumentException;
use LogicException;
use OCA\OpenRegister\Db\CaseItemAudit;
use OCA\OpenRegister\Db\CaseItemAuditMapper;
use OCA\OpenRegister\Db\FlowTimerFire;
use OCA\OpenRegister\Db\FlowTimerFireMapper;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ImportPreviewMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\CaseItemAuditMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowTimerFireMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ImportPreview::class)]
#[UsesClass(\OCA\OpenRegister\Db\CaseItemAudit::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowTimerFire::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class PreviewAuditFireMappersMigratedTest extends TestCase {

	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(
			$this,
			[
				'openregister_import_previews',
				'openregister_case_item_audit',
				'openregister_flow_timer_fires',
			]
		);
	}//end setUp()

	/**
	 * A preview for the given actor in the given state.
	 *
	 * @param ImportPreviewMapper $mapper The mapper.
	 * @param string              $actor  The actor.
	 * @param string              $state  The state.
	 *
	 * @return ImportPreview
	 */
	private static function preview(ImportPreviewMapper $mapper, string $actor, string $state): ImportPreview {
		return $mapper->createFromArray(data: ['policy' => 'create', 'state' => $state, 'createdBy' => $actor, 'notAField' => 'ignored']);
	}//end preview()

	/**
	 * The ids of the given entities, in the order they came back.
	 *
	 * @param array $rows The entities.
	 *
	 * @return int[]
	 */
	private static function ids(array $rows): array {
		return array_map(static fn ($row): int => (int) $row->getId(), $rows);
	}//end ids()

	/**
	 * Previews read by id and uuid; an actor's previews newest first, by state, paged.
	 *
	 * @return void
	 */
	public function testImportPreviewReads(): void {
		$mapper = new ImportPreviewMapper(db: $this->database->idbConnection());
		$one    = self::preview($mapper, 'jan', ImportPreview::STATE_PREVIEWED);
		self::preview($mapper, 'piet', ImportPreview::STATE_PREVIEWED);
		$three = self::preview($mapper, 'jan', ImportPreview::STATE_COMMITTED);
		$four  = self::preview($mapper, 'jan', ImportPreview::STATE_PREVIEWED);

		self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $one->getUuid());
		self::assertSame('jan', $one->getCreatedBy());
		self::assertNotNull($one->getCreated());
		self::assertSame($one->getUuid(), $mapper->find(id: (int) $one->getId())->getUuid());
		self::assertSame($three->getId(), $mapper->findByUuid(uuid: (string) $three->getUuid())->getId());

		self::assertSame(self::ids([$four, $three, $one]), self::ids($mapper->findByActor(createdBy: 'jan')));
		self::assertSame(
			self::ids([$four, $one]),
			self::ids($mapper->findByActor(createdBy: 'jan', query: new ListQuery(limit: ListQuery::UNBOUNDED, filters: ['state' => ImportPreview::STATE_PREVIEWED])))
		);
		self::assertSame(self::ids([$three]), self::ids($mapper->findByActor(createdBy: 'jan', query: new ListQuery(limit: 1, offset: 1))));

		$this->expectException(DoesNotExistException::class);
		$mapper->find(id: 999);
	}//end testImportPreviewReads()

	/**
	 * Prune candidates are older than the cutoff, unpruned and not in flight, oldest first, capped at least at one.
	 *
	 * @return void
	 */
	public function testImportPreviewPruneCandidatesAndPersist(): void {
		$mapper  = new ImportPreviewMapper(db: $this->database->idbConnection());
		$old     = self::preview($mapper, 'jan', ImportPreview::STATE_PREVIEWED);
		$running = self::preview($mapper, 'jan', ImportPreview::STATE_PREVIEWING);
		$commit  = self::preview($mapper, 'jan', ImportPreview::STATE_COMMITTING);
		$pruned  = self::preview($mapper, 'jan', ImportPreview::STATE_COMMITTED);
		$older   = self::preview($mapper, 'jan', ImportPreview::STATE_FAILED);
		$young   = self::preview($mapper, 'jan', ImportPreview::STATE_COMMITTED);

		$stamps = [
			[$old, '2026-01-05'],
			[$running, '2026-01-01'],
			[$commit, '2026-01-01'],
			[$pruned, '2026-01-01'],
			[$older, '2026-01-02'],
			[$young, '2026-03-01'],
		];
		foreach ($stamps as [$preview, $day]) {
			$preview->setCreated(new DateTime($day));
		}

		$pruned->setRowsPrunedAt(new DateTime('2026-02-01'));
		foreach ($stamps as [$preview]) {
			$preview->setUpdated(new DateTime('2000-01-01'));
			$mapper->persist(preview: $preview);
		}

		self::assertGreaterThan(2000, (int) $mapper->find(id: (int) $old->getId())->getUpdated()->format('Y'));

		$cutoff = new DateTime('2026-02-01');
		self::assertSame(self::ids([$older, $old]), self::ids($mapper->findUnprunedBefore(before: $cutoff, limit: 10)));
		self::assertSame(self::ids([$older]), self::ids($mapper->findUnprunedBefore(before: $cutoff, limit: 0)));
	}//end testImportPreviewPruneCandidatesAndPersist()

	/**
	 * An audit row for the given item.
	 *
	 * @param int    $item  The plan item id.
	 * @param string $state The state moved to.
	 *
	 * @return CaseItemAudit
	 */
	private static function auditRow(int $item, string $state): CaseItemAudit {
		$row = new CaseItemAudit();
		$row->setCaseItemId($item);
		$row->setToState($state);
		$row->setCause('manual');
		return $row;
	}//end auditRow()

	/**
	 * Insert stamps created; an item's rows and several items' rows read in id order; none for an empty list.
	 *
	 * @return void
	 */
	public function testCaseItemAuditAppendAndRead(): void {
		$mapper = new CaseItemAuditMapper(db: $this->database->idbConnection());
		$first  = $mapper->insert(entity: self::auditRow(1, 'active'));
		$second = $mapper->insert(entity: self::auditRow(2, 'active'));
		$given  = self::auditRow(1, 'completed');
		$given->setCreated(new DateTime('2026-01-02 03:04:05'));
		$third = $mapper->insert(entity: $given);
		$mapper->insert(entity: self::auditRow(3, 'active'));

		self::assertNotNull($first->getCreated());
		self::assertSame('2026-01-02 03:04:05', $third->getCreated()->format('Y-m-d H:i:s'));
		self::assertSame(self::ids([$first, $third]), self::ids($mapper->findForItem(caseItemId: 1)));
		self::assertSame([], $mapper->findForItem(caseItemId: 9));
		self::assertSame(self::ids([$first, $second, $third]), self::ids($mapper->findForItems(caseItemIds: [2, 'x' => 1])));
		self::assertSame([], $mapper->findForItems(caseItemIds: []));
	}//end testCaseItemAuditAppendAndRead()

	/**
	 * The audit refuses another entity, an update and a delete.
	 *
	 * @return void
	 */
	public function testCaseItemAuditRefusals(): void {
		$mapper = new CaseItemAuditMapper(db: $this->database->idbConnection());
		$row    = $mapper->insert(entity: self::auditRow(1, 'active'));

		foreach (['update', 'delete'] as $method) {
			try {
				$mapper->$method($row);
				self::fail($method.' was accepted');
			} catch (LogicException $refusal) {
				self::assertStringContainsString('append-only', $refusal->getMessage());
			}
		}

		self::assertCount(1, $mapper->findForItem(caseItemId: 1));
		$this->expectException(InvalidArgumentException::class);
		$mapper->insert(entity: new FlowTimerFire());
	}//end testCaseItemAuditRefusals()

	/**
	 * A fire for the given timer and rung.
	 *
	 * @param string $timer The timer uuid.
	 * @param string $rung  The rung key.
	 *
	 * @return FlowTimerFire
	 */
	private static function fire(string $timer, string $rung): FlowTimerFire {
		$fire = new FlowTimerFire();
		$fire->setTimerUuid($timer);
		$fire->setRungKey($rung);
		$fire->setFiredAt(new DateTime('2026-01-01'));
		return $fire;
	}//end fire()

	/**
	 * A rung is claimed once: the second claim answers null; a timer's fires read in id order.
	 *
	 * @return void
	 */
	public function testTimerFireClaimOnce(): void {
		$this->database->nameTheIndexInUniqueErrors();
		$mapper = new FlowTimerFireMapper(db: $this->database->idbConnection());

		$first = $mapper->claim(fire: self::fire('t-1', 'reminder'));
		self::assertInstanceOf(FlowTimerFire::class, $first);
		self::assertNotNull($first->getCreated());
		self::assertNull($mapper->claim(fire: self::fire('t-1', 'reminder')));

		$second = $mapper->claim(fire: self::fire('t-1', 'escalation'));
		$mapper->claim(fire: self::fire('t-2', 'reminder'));
		self::assertSame(self::ids([$first, $second]), self::ids($mapper->findByTimer(timerUuid: 't-1')));
		self::assertSame([], $mapper->findByTimer(timerUuid: 't-9'));
	}//end testTimerFireClaimOnce()

	/**
	 * The fire ledger refuses another entity, an update and a delete; a failure that is not a duplicate is not swallowed.
	 *
	 * @return void
	 */
	public function testTimerFireRefusals(): void {
		$mapper = new FlowTimerFireMapper(db: $this->database->idbConnection());
		$fire   = $mapper->insert(entity: self::fire('t-1', 'reminder'));

		foreach (['update', 'delete'] as $method) {
			try {
				$mapper->$method($fire);
				self::fail($method.' was accepted');
			} catch (LogicException $refusal) {
				self::assertStringContainsString('append-only', $refusal->getMessage());
			}
		}

		try {
			$mapper->insert(entity: new CaseItemAudit());
			self::fail('another entity was accepted');
		} catch (InvalidArgumentException $refusal) {
			self::assertStringContainsString('FlowTimerFire', $refusal->getMessage());
		}

		$this->database->nameTheIndexInUniqueErrors();
		$incomplete = new FlowTimerFire();
		$incomplete->setTimerUuid('t-1');
		$this->expectException(\Doctrine\DBAL\Exception\NotNullConstraintViolationException::class);
		$mapper->claim(fire: $incomplete);
	}//end testTimerFireRefusals()
}//end class

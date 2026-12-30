<?php

/**
 * StateHistoryMapper and ImportPreviewRowMapper: the statements no test ran.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Db\ImportPreviewRowMapper;
use OCA\OpenRegister\Db\StateHistoryMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * StateHistoryMapper findObjectUuidsEverAt/deleteForObject/pruneClosedIntervalsBefore; ImportPreviewRowMapper findFailed.
 */
#[CoversClass(\OCA\OpenRegister\Db\ImportPreviewRowMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\StateHistoryMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ImportPreviewRow::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class StateHistoryAndImportPreviewRowReadsTest extends TestCase {
	use RecordsQueries;

	public function testObjectsEverAtAValueAreDistinctCappedAndSkipRowsWithoutAUuid(): void {
		$this->results[] = [['object_uuid' => 'o-1'], ['object_uuid' => null], ['object_uuid' => 'o-2']];

		$uuids = (new StateHistoryMapper($this->recordingDb()))->findObjectUuidsEverAt('status', 'open');

		$this->assertSame(['o-1', 'o-2'], $uuids);
		$this->assertSame(
			'selectDistinct(object_uuid) from(openregister_state_history) where(eq(property, :p0)) andWhere(eq(value, :p1)) setMaxResults('.StateHistoryMapper::CANDIDATE_LIMIT.') executeQuery()',
			$this->sql()
		);
		$this->assertSame(['status', 'open'], $this->boundValues());
	}//end testObjectsEverAtAValueAreDistinctCappedAndSkipRowsWithoutAUuid()

	public function testAnObjectsHistoryIsDeletedWholeOrItsClosedIntervalsUpToTheHorizon(): void {
		$this->outcomes = [5, 2];
		$horizon = new DateTime('2025-12-06');
		$mapper = new StateHistoryMapper($this->recordingDb());

		$this->assertSame(5, $mapper->deleteForObject('o-1'));
		$this->assertSame(2, $mapper->pruneClosedIntervalsBefore('o-1', $horizon));

		$this->assertSame('delete(openregister_state_history) where(eq(object_uuid, :p0)) executeStatement()', $this->sql(0));
		$this->assertSame(
			'delete(openregister_state_history) where(eq(object_uuid, :p1)) andWhere(isNotNull(left_at)) andWhere(lte(left_at, :p2)) executeStatement()',
			$this->sql(1)
		);
		$this->assertSame([$horizon, IQueryBuilder::PARAM_DATETIME_MUTABLE], $this->params[':p2']);
	}//end testAnObjectsHistoryIsDeletedWholeOrItsClosedIntervalsUpToTheHorizon()

	public function testFailedPreviewRowsAreSkippedRefusedOrFailedInSourceOrderAndPaged(): void {
		$this->results[] = [['id' => 1, 'preview_id' => 4]];

		$rows = (new ImportPreviewRowMapper($this->recordingDb()))->findFailed(4, new ListQuery(limit: 20, offset: 40));

		$this->assertCount(1, $rows);
		$this->assertSame(
			'select(*) from(openregister_import_preview_rows) where(eq(preview_id, :p0)) andWhere(orX(in(decision, :p1), eq(outcome, :p2))) orderBy(source_row, ASC) setMaxResults(20) setFirstResult(40) executeQuery()',
			$this->sql()
		);
		$this->assertSame([[ImportPreviewRow::DECISION_SKIP, ImportPreviewRow::DECISION_REFUSE], IQueryBuilder::PARAM_STR_ARRAY], $this->params[':p1']);
		$this->assertSame(ImportPreviewRow::OUTCOME_FAILED, $this->bound(':p2'));
	}//end testFailedPreviewRowsAreSkippedRefusedOrFailedInSourceOrderAndPaged()
}//end class

<?php

/**
 * A run list narrows to the runs one run started, so a run page can link its sub-runs.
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
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\FlowRunFilter;
use OCA\OpenRegister\Db\FlowRunListing;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowRunViewer;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
final class FlowRunMapperParentFilterTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * A mapper on a recording connection serving these rows per query.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $rows Rows per executeQuery().
	 *
	 * @return FlowRunMapper The mapper.
	 */
	private function mapper(array $rows): FlowRunMapper {
		$this->queryLog = [];
		$this->builderCount = 0;
		$this->parameterCount = 0;
		$this->queuedRows = $rows;

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

		return new FlowRunMapper($db);
	}

	private function parentConditions(): array {
		return array_values(array_filter($this->queryLog, static fn (string $line): bool => str_contains($line, 'parent_run_uuid')));
	}

	public function testAParentNarrowsTheListToTheRunsItStarted(): void {
		$mapper = $this->mapper([[['id' => 2, 'uuid' => 'child-1', 'flow_id' => 'f2', 'status' => 'completed']]]);

		$runs = $mapper->findAllRuns(
			new FlowRunListing(filter: new FlowRunFilter(parentRunUuid: 'parent-1')),
			new FlowRunViewer(requesterUid: null, ownedFlowIds: [])
		);

		$where = array_filter($this->parentConditions(), static fn (string $line): bool => str_contains($line, 'andWhere(eq(parent_run_uuid'));
		$this->assertCount(1, $where);
		$bound = array_filter($this->queryLog, static fn (string $line): bool => str_contains($line, ' param ') && str_contains($line, 'parent-1'));
		$this->assertCount(1, $bound);
		$this->assertSame('child-1', $runs[0]->getUuid());
	}

	public function testNoParentOrAnEmptyOneLeavesTheListWhole(): void {
		$viewer = new FlowRunViewer(requesterUid: null, ownedFlowIds: []);

		$this->mapper([[]])->findAllRuns(new FlowRunListing(), $viewer);
		$this->assertSame([], $this->parentConditions());

		$this->mapper([[]])->findAllRuns(new FlowRunListing(filter: new FlowRunFilter(parentRunUuid: '')), $viewer);
		$this->assertSame([], $this->parentConditions());
	}
}

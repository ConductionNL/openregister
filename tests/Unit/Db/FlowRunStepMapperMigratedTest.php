<?php

/**
 * The flow run step mapper's plain readers against the migrated table.
 *
 * FlowRunStepOrderingMapperTest and FlowRunStepMapperSequenceTest pin these on
 * a recording query builder. These tests run them as SQL on the migrated
 * `openregister_flow_steps` table: a run's steps in branch, sequence and id
 * order, the highest sequence a run reached, the steps of one node type
 * (by status, newest first, capped), and deleting a run's steps or those
 * created before a day.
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
use OCA\OpenRegister\Db\FlowRunStep;
use OCA\OpenRegister\Db\FlowRunStepMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\FlowRunStepMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRunStep::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class FlowRunStepMapperMigratedTest extends TestCase {

	private FlowRunStepMapper $mapper;

	protected function setUp(): void {
		$database     = new MigratedSqliteDatabase($this, ['openregister_flow_steps']);
		$this->mapper = new FlowRunStepMapper(db: $database->idbConnection());

		// [node, run, nodeType, ordinalPath, sequence, status, created].
		$rows = [
			['n-4', 'run-1', 'http', '1.2', 0, FlowRunStep::STATUS_OK, '2026-12-05'],
			['n-1', 'run-1', 'start', '1', 0, FlowRunStep::STATUS_OK, '2026-12-01'],
			['n-3', 'run-1', 'http', '1.1', 2, FlowRunStep::STATUS_FAILED, '2026-12-04'],
			['n-2', 'run-1', 'http', '1.1', 1, FlowRunStep::STATUS_OK, '2026-12-03'],
			['n-5', 'run-2', 'http', '1', 7, FlowRunStep::STATUS_FAILED, '2026-12-06'],
			['n-6', 'run-1', 'http', '1.1', 1, FlowRunStep::STATUS_OK, '2026-12-06'],
		];
		foreach ($rows as [$node, $run, $type, $path, $sequence, $status, $created]) {
			$step = new FlowRunStep();
			$step->setRunUuid($run);
			$step->setFlowId('flow-1');
			$step->setNodeId($node);
			$step->setNodeType($type);
			$step->setOrdinalPath($path);
			$step->setSequence($sequence);
			$step->setStatus($status);
			$step->setCreated(new DateTime($created . ' 09:00:00'));
			$this->mapper->insert($step);
		}
	}//end setUp()

	/**
	 * The node ids of the given steps, in the order they came back.
	 *
	 * @param FlowRunStep[] $steps The steps.
	 *
	 * @return string[]
	 */
	private static function nodes(array $steps): array {
		return array_map(static fn (FlowRunStep $step): string => (string) $step->getNodeId(), $steps);
	}//end nodes()

	/**
	 * A run's steps by branch path, then sequence, then id; its highest sequence.
	 *
	 * @return void
	 */
	public function testRunStepsInCanonicalOrder(): void {
		$this->assertSame(['n-1', 'n-2', 'n-6', 'n-3', 'n-4'], self::nodes($this->mapper->findByRun(runUuid: 'run-1')));
		$this->assertSame(2, $this->mapper->highestSequence(runUuid: 'run-1'));
		$this->assertSame(7, $this->mapper->highestSequence(runUuid: 'run-2'));
		$this->assertSame(-1, $this->mapper->highestSequence(runUuid: 'run-none'));
	}//end testRunStepsInCanonicalOrder()

	/**
	 * The steps of one node type, by status, newest first, capped (at least one).
	 *
	 * @return void
	 */
	public function testFindByNodeType(): void {
		$this->assertSame(['n-6', 'n-5', 'n-2', 'n-3', 'n-4'], self::nodes($this->mapper->findByNodeType(nodeType: 'http')));
		$this->assertSame(['n-5', 'n-3'], self::nodes($this->mapper->findByNodeType(nodeType: 'http', filter: ['status' => FlowRunStep::STATUS_FAILED])));
		$this->assertSame(['n-6', 'n-5'], self::nodes($this->mapper->findByNodeType(nodeType: 'http', filter: ['limit' => 2])));
		$this->assertSame(['n-6'], self::nodes($this->mapper->findByNodeType(nodeType: 'http', filter: ['limit' => 0])));
	}//end testFindByNodeType()

	/**
	 * Deleting one run's steps, and the steps created before a day.
	 *
	 * @return void
	 */
	public function testDeletes(): void {
		$this->assertSame(1, $this->mapper->deleteByRun(runUuid: 'run-2'));
		$this->assertSame(-1, $this->mapper->highestSequence(runUuid: 'run-2'));

		$this->assertSame(2, $this->mapper->deleteOlderThan(before: new DateTime('2026-12-04 00:00:00')));
		$this->assertSame(['n-6', 'n-3', 'n-4'], self::nodes($this->mapper->findByRun(runUuid: 'run-1')));
	}//end testDeletes()
}//end class

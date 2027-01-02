<?php

/**
 * OpenRegister FlowRunMapperSupport
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\FlowRun
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\FlowRun;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunFilter;
use OCA\OpenRegister\Db\StoredMomentTrait;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\RecordEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\FlowRunEnding;
use OCP\AppFramework\Db\Entity;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * The parts of the flow-run mapper that are not its query vocabulary.
 *
 * Terminal-status handling around an update, narrowing a run query to a
 * filter, and folding query rows into the shapes the mapper returns. Kept
 * apart so the mapper holds only the named questions it answers.
 *
 * @spec openspec/specs/flow-runs/spec.md
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
 */
class FlowRunMapperSupport extends FlowRunConditions {
	use StoredMomentTrait;

	/**
	 * Constructor.
	 *
	 * @param RecordEventsInterface|null $entityEvents Publishes run terminality; null leaves it unannounced.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function __construct(
		private readonly ?RecordEventsInterface $entityEvents = null,
	) {

	}//end __construct()

	/**
	 * The run to persist: place items bounded, final items stored as a sample.
	 *
	 * @param Entity $entity The run being updated.
	 *
	 * @return FlowRun The copy to write.
	 *
	 * @throws InvalidArgumentException When the entity is not a flow run.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function persistable(Entity $entity): FlowRun {
		if ($entity instanceof FlowRun === false) {
			throw new InvalidArgumentException('FlowRunMapper persists FlowRun entities only.');
		}

		if ($entity->isTerminal() === true && $entity->getFinishedAt() === null) {
			$entity->setFinishedAt(new DateTime());
		}

		(new FlowRunTerminalPlaceItems())->compact(run: $entity);

		return $this->withSharedValuesOnce(run: (new FlowRunTerminalItems())->persistable(run: $entity), original: $entity);

	}//end persistable()

	/**
	 * The run to write with the place items' shared values stored once.
	 *
	 * The caller's run keeps its items as they are; a copy carries the packed
	 * form, so only the written column changes.
	 *
	 * @param FlowRun $run      The run to write.
	 * @param FlowRun $original The caller's run.
	 *
	 * @return FlowRun The run to write.
	 *
	 * @spec openspec/changes/flow-explode-shared-record/specs/flow-engine/spec.md
	 */
	private function withSharedValuesOnce(FlowRun $run, FlowRun $original): FlowRun {
		if (array_key_exists('placeItems', $run->getUpdatedFields()) === false || is_array($run->getPlaceItems()) === false) {
			return $run;
		}

		$packed = (new FlowRunSharedValues())->packed(placeItems: $run->getPlaceItems());
		if (array_key_exists(FlowRunSharedValues::STORE_KEY, $packed) === false) {
			return $run;
		}

		$stored = $run;
		if ($run === $original) {
			$stored = clone $run;
		}

		$stored->setPlaceItems($packed);

		return $stored;
	}//end withSharedValuesOnce()

	/**
	 * The run to hand back, announcing terminality after the write.
	 *
	 * @param Entity $original The run the caller holds.
	 * @param Entity $written  What the write returned.
	 *
	 * @return FlowRun The run for the caller.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function finish(Entity $original, Entity $written): FlowRun {
		if ($original instanceof FlowRun === false || $written instanceof FlowRun === false) {
			throw new InvalidArgumentException('FlowRunMapper persists FlowRun entities only.');
		}

		$updated = (new FlowRunTerminalItems())->returned(original: $original, written: $written);

		if ($this->entityEvents !== null && $updated->isTerminal() === true) {
			$ending = new FlowRunEnding(runUuid: (string)$updated->getUuid(), status: (string)$updated->getStatus());
			$this->entityEvents->flowRunTerminal(ending: $ending->withFailedWrites(count: $updated->failedWrites()));
		}

		return $updated;

	}//end finish()


	/**
	 * Narrow a run list to a filter.
	 *
	 * @param IQueryBuilder $qb     The query being built.
	 * @param FlowRunFilter $filter The filters.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function narrowToFilter(IQueryBuilder $qb, FlowRunFilter $filter): void {
		$this->narrowToFlow(qb: $qb, flowId: $filter->flows->flowId);
		$this->narrowToFlowSet(qb: $qb, flowIds: $filter->flows->flowIds);
		$this->narrowToSince(qb: $qb, since: $filter->since);
		$this->narrowToStatus(qb: $qb, status: $filter->status);
		$this->narrowToParent(qb: $qb, parentRunUuid: $filter->parentRunUuid);

	}//end narrowToFilter()

	/**
	 * Narrow a run list to the runs one run started.
	 *
	 * @param IQueryBuilder $qb            The query being built.
	 * @param string|null   $parentRunUuid The parent run; null or empty means no restriction.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
	 */
	private function narrowToParent(IQueryBuilder $qb, string|null $parentRunUuid): void {
		if ($parentRunUuid !== null && $parentRunUuid !== '') {
			$qb->andWhere($qb->expr()->eq('parent_run_uuid', $qb->createNamedParameter($parentRunUuid)));
		}
	}//end narrowToParent()

	/**
	 * Narrow a run list to one flow.
	 *
	 * @param IQueryBuilder $qb     The query being built.
	 * @param string|null   $flowId One flow; null or empty means no restriction.
	 *
	 * @return void
	 */
	private function narrowToFlow(IQueryBuilder $qb, string|null $flowId): void {
		if ($flowId !== null && $flowId !== '') {
			$qb->andWhere($qb->expr()->eq('flow_id', $qb->createNamedParameter($flowId)));
		}
	}//end narrowToFlow()

	/**
	 * Narrow a run list to a set of flows.
	 *
	 * @param IQueryBuilder      $qb      The query being built.
	 * @param array<int, string> $flowIds Any of these flows; empty means no restriction.
	 *
	 * @return void
	 */
	private function narrowToFlowSet(IQueryBuilder $qb, array $flowIds): void {
		if (empty($flowIds) === false) {
			$qb->andWhere($qb->expr()->in('flow_id', $qb->createNamedParameter(array_values($flowIds), IQueryBuilder::PARAM_STR_ARRAY)));
		}
	}//end narrowToFlowSet()

	/**
	 * Narrow a run list to runs created since a moment.
	 *
	 * @param IQueryBuilder $qb    The query being built.
	 * @param DateTime|null $since Only runs created at or after this moment.
	 *
	 * @return void
	 */
	private function narrowToSince(IQueryBuilder $qb, DateTime|null $since): void {
		if ($since !== null) {
			$qb->andWhere($qb->expr()->gte('created', $qb->createNamedParameter($since, IQueryBuilder::PARAM_DATETIME_MUTABLE)));
		}
	}//end narrowToSince()

	/**
	 * Narrow a run list to one status.
	 *
	 * @param IQueryBuilder $qb     The query being built.
	 * @param string|null   $status One status; null or empty means no restriction.
	 *
	 * @return void
	 */
	private function narrowToStatus(IQueryBuilder $qb, string|null $status): void {
		if ($status !== null && $status !== '') {
			$qb->andWhere($qb->expr()->eq('status', $qb->createNamedParameter($status)));
		}
	}//end narrowToStatus()

	/**
	 * The flow ids a query's rows carry, in order.
	 *
	 * @param IQueryBuilder $qb The query selecting a flow_id column.
	 *
	 * @return array<int, string> The flow ids.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function flowIds(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$flowIds = [];
		while (($row = $result->fetch()) !== false) {
			$flowIds[] = (string)$row['flow_id'];
		}

		$result->closeCursor();

		return $flowIds;

	}//end flowIds()

	/**
	 * Run counts per flow and status.
	 *
	 * @param IQueryBuilder $qb The query selecting flow_id, status and total.
	 *
	 * @return array<string, array<string, int>> The counts.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function statusCounts(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$counts = [];
		while (($row = $result->fetch()) !== false) {
			$counts[(string)$row['flow_id']][(string)$row['status']] = (int)$row['total'];
		}

		$result->closeCursor();

		return $counts;

	}//end statusCounts()

	/**
	 * Creation moments keyed by run uuid.
	 *
	 * @param IQueryBuilder $qb The query selecting uuid and created.
	 *
	 * @return array<string, DateTime> The moments.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function starts(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$starts = [];
		while (($row = $result->fetch()) !== false) {
			$created = $this->storedMoment(value: $row['created'] ?? null);
			if ($created !== null && (string)($row['uuid'] ?? '') !== '') {
				$starts[(string)$row['uuid']] = $created;
			}
		}

		$result->closeCursor();

		return $starts;

	}//end starts()
}//end class

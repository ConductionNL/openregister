<?php

/**
 * Reads and rebuilds the indexed trigger set.
 *
 * The rows here are DERIVED — `FlowTriggerDerivation` reads a flow's trigger
 * nodes and this writes the result. Nothing else may write them: a row that is
 * not reproducible from the flow's nodes is a subscription with no visible
 * cause, which is the failure mode the whole node model exists to remove.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-trigger-matching-must-not-scale-with-the-number-of-flows
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Db\Flow\FlowTriggerSet;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * The indexed trigger set.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-trigger-matching-must-not-scale-with-the-number-of-flows
 */
class FlowTriggerMapper implements FlowTriggerMapperInterface {

	/**
	 * The table holding the derived trigger set.
	 *
	 * @var string
	 */
	public const TABLE = 'openregister_flow_triggers';

	/**
	 * How long, in seconds, an index read is reused.
	 */
	private const HELD_SECONDS = 5;

	/**
	 * Index reads, by question, each with the time it expires.
	 *
	 * Every object event asks the index (a create fires several events), so
	 * one request reads each answer once. Any write through this mapper clears
	 * it; the expiry bounds what a long-running worker can miss from another
	 * process.
	 *
	 * @var array<string, array{until: int, uuids: array<int, string>}>
	 */
	private array $held = [];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection      $db    The database connection.
	 * @param FlowReadCache|null $reads The answers shared across requests, null to read every time.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ?FlowReadCache $reads = null,
	) {

	}//end __construct()

	/**
	 * The UUIDs of enabled flows subscribed to one event on one register and schema.
	 *
	 * ONE indexed read, whatever the number of flows or the number of triggers
	 * each carries. The register and schema slugs are matched exactly.
	 *
	 * @param string            $event The event id.
	 * @param RegisterSchemaRef $table The register and schema slugs the event fired on.
	 *
	 * @return array<int, string> The flow UUIDs, each at most once.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-trigger-matching-must-not-scale-with-the-number-of-flows
	 */
	#[\Override]
	public function flowUuidsSubscribedTo(string $event, RegisterSchemaRef $table): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('flow_uuid')
			->from(self::TABLE)
			->where($qb->expr()->eq('event', $qb->createNamedParameter($event)))
			->andWhere($qb->expr()->eq('register', $qb->createNamedParameter((string)$table->register)))
			->andWhere($qb->expr()->eq('schema_slug', $qb->createNamedParameter((string)$table->schema)))
			->andWhere($qb->expr()->eq('enabled', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)));

		return $this->heldFlowUuids(key: implode("\0", ['subscribed', $event, (string)$table->register, (string)$table->schema]), qb: $qb);
	}//end flowUuidsSubscribedTo()

	/**
	 * The flow UUIDs a select answers, read once while held.
	 *
	 * @param string        $key The question the select asks.
	 * @param IQueryBuilder $qb  The select, run only when nothing is held.
	 *
	 * @return array<int, string> The flow UUIDs.
	 */
	private function heldFlowUuids(string $key, IQueryBuilder $qb): array {
		$held = ($this->held[$key] ?? null);
		if ($held !== null && $held['until'] >= time()) {
			return $held['uuids'];
		}

		$uuids = $this->sharedFlowUuids(key: $key, qb: $qb);

		$this->held[$key] = ['until' => time() + self::HELD_SECONDS, 'uuids' => $uuids];

		return $uuids;
	}//end heldFlowUuids()

	/**
	 * The flow UUIDs a select answers, from the answers shared across requests when there are any.
	 *
	 * @param string        $key The question the select asks.
	 * @param IQueryBuilder $qb  The select, run only when nothing is shared.
	 *
	 * @return array<int, string> The flow UUIDs.
	 */
	private function sharedFlowUuids(string $key, IQueryBuilder $qb): array {
		if ($this->reads === null) {
			return $this->flowUuidsOf(qb: $qb);
		}

		$uuids = $this->reads->remember(question: 'triggers' . "\0" . $key, read: fn (): array => $this->flowUuidsOf(qb: $qb));

		return array_values(array: array_map(callback: 'strval', array: $uuids));
	}//end sharedFlowUuids()

	/**
	 * Run a select of the flow_uuid column and return the uuids as strings.
	 *
	 * @param IQueryBuilder $qb The select.
	 *
	 * @return array<int, string> The flow UUIDs.
	 */
	private function flowUuidsOf(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$uuids = [];
		while (($row = $result->fetch()) !== false) {
			$uuids[] = (string)$row['flow_uuid'];
		}

		$result->closeCursor();

		return $uuids;
	}//end flowUuidsOf()

	/**
	 * Every trigger row that names one schema, whatever the register or event.
	 *
	 * The rule inventory asks a different question from the hot path: not "does
	 * this event on this register and schema match a flow" but "which flows can
	 * act on objects of this schema at all". A disabled row is returned too,
	 * because a switched-off rule is exactly what the inventory has to show.
	 *
	 * @param string $schemaSlug The schema's slug, as the trigger node names it.
	 *
	 * @return array<int, array{flow_uuid: string, event: string, register: string, enabled: bool}> The rows.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function findBySchema(string $schemaSlug): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('flow_uuid', 'event', 'register', 'enabled')
			->from(self::TABLE)
			->where($qb->expr()->eq('schema_slug', $qb->createNamedParameter($schemaSlug)))
			->orderBy('flow_uuid', 'ASC')
			->addOrderBy('event', 'ASC');

		$result = $qb->executeQuery();
		$rows = [];
		while (($row = $result->fetch()) !== false) {
			$rows[] = $this->typedTriggerRow(row: $row);
		}

		$result->closeCursor();

		return $rows;
	}//end findBySchema()

	/**
	 * A trigger row with its values typed.
	 *
	 * @param array<string, mixed> $row The stored row.
	 *
	 * @return array{flow_uuid: string, event: string, register: string, enabled: bool}
	 */
	private function typedTriggerRow(array $row): array {
		return [
			'flow_uuid' => (string)$row['flow_uuid'],
			'event' => (string)$row['event'],
			'register' => (string)$row['register'],
			'enabled' => (bool)$row['enabled'],
		];
	}//end typedTriggerRow()

	/**
	 * The UUIDs of every flow represented in the index.
	 *
	 * Used to decide, in one read, which flows the column fallback still owns.
	 *
	 * @return array<int, string> The flow UUIDs.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-the-cutover-from-trigger-columns-to-trigger-nodes-must-be-proven-per-flow
	 */
	#[\Override]
	public function representedFlowUuids(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('flow_uuid')->from(self::TABLE);

		return $this->heldFlowUuids(key: 'represented', qb: $qb);
	}//end representedFlowUuids()

	/**
	 * Replace one flow's trigger rows with the given set.
	 *
	 * Delete-then-insert rather than a diff: the set is small, and a diff would
	 * have to decide what "the same trigger" means when a node's config is
	 * edited — getting that wrong leaves a flow subscribed to an event it no
	 * longer declares, which is the one outcome worse than not being subscribed.
	 *
	 * @param FlowTriggerSet $set The flow's UUID, its derived triggers (each event/register/schema) and whether it is enabled.
	 *
	 * @return int The number of rows written.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-trigger-matching-must-not-scale-with-the-number-of-flows
	 */
	#[\Override]
	public function replaceFor(FlowTriggerSet $set): int {
		$this->deleteFor(flowUuid: $set->flowUuid);

		foreach ($set->triggers as $trigger) {
			$this->insertRow(row: self::triggerRow(flowUuid: $set->flowUuid, trigger: $trigger), enabled: $set->enabled);
		}

		return count($set->triggers);
	}//end replaceFor()

	/**
	 * The columns of one flow's trigger, before the enabled flag.
	 *
	 * @param string               $flowUuid The flow's UUID.
	 * @param array<string, mixed> $trigger  The derived trigger: event, register and schema.
	 *
	 * @return array<string, string> The flow uuid, event, register and schema slug, by column.
	 */
	private static function triggerRow(string $flowUuid, array $trigger): array {
		return [
			'flow_uuid' => $flowUuid,
			'event' => (string)$trigger['event'],
			'register' => (string)$trigger['register'],
			'schema_slug' => (string)$trigger['schema'],
		];
	}//end triggerRow()

	/**
	 * Insert one trigger row.
	 *
	 * @param array<string, string> $row     The flow uuid, event, register and schema slug, by column.
	 * @param bool                  $enabled Whether the flow is enabled.
	 *
	 * @return void
	 */
	private function insertRow(array $row, bool $enabled): void {
		$qb = $this->db->getQueryBuilder();
		$values = [];
		foreach ($row as $column => $value) {
			$values[$column] = $qb->createNamedParameter($value);
		}

		$values['enabled'] = $qb->createNamedParameter($enabled, IQueryBuilder::PARAM_BOOL);
		$qb->insert(self::TABLE)->values($values);
		$this->held = [];
		$this->reads?->forget();
		$qb->executeStatement();
		$this->reads?->forget();
	}//end insertRow()

	/**
	 * Drop one flow's trigger rows.
	 *
	 * @param string $flowUuid The flow's UUID.
	 *
	 * @return int The number of rows removed.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-trigger-matching-must-not-scale-with-the-number-of-flows
	 */
	#[\Override]
	public function deleteFor(string $flowUuid): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq('flow_uuid', $qb->createNamedParameter($flowUuid)));
		$this->held = [];
		$this->reads?->forget();
		$deleted = $qb->executeStatement();
		$this->reads?->forget();

		return $deleted;
	}//end deleteFor()
	/**
	 * Delete trigger rows whose flow no longer exists.
	 *
	 * `FlowService::delete()` forgets a flow's rows, but a flow removed before
	 * that cascade, or straight from the table, left them: every matching event
	 * then named a flow nobody could load (88 `object.created` runs queued for
	 * one deleted flow, two days running). Only rows whose `flow_uuid` has no
	 * `openregister_flows` row are removed.
	 *
	 * @return int The number of orphaned rows removed.
	 *
	 * @spec openspec/changes/flow-import-hygiene/specs/flow-import-hygiene/spec.md#requirement-a-deleted-flow-keeps-no-trigger-subscription
	 */
	#[\Override]
	public function deleteOrphaned(): int {
		$qb = $this->db->getQueryBuilder();
		$sub = $this->db->getQueryBuilder();
		$sub->select('uuid')->from('openregister_flows');
		$qb->delete(self::TABLE)
			->where($qb->expr()->notIn('flow_uuid', $qb->createFunction('(' . $sub->getSQL() . ')')));
		$this->held = [];
		$this->reads?->forget();

		return (int)$qb->executeStatement();
	}//end deleteOrphaned()
}//end class

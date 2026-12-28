<?php

/**
 * Keeps the due-moment index of calendar flow triggers in step with the records.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * Every calendar trigger (`openregister.trigger-calendar`) holds one row per
 * record of its schema that carries a date: the date value and the moment it
 * comes due. A changed date moves the moment and makes it wait again, a
 * cleared date or a deleted record removes it. A record whose date did not
 * change keeps its row, fired or not, so one date value starts at most one run.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowMoment;
use OCA\OpenRegister\Db\FlowMomentMapper;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Writes, moves and removes the moments of calendar triggers.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
 */
class FlowCalendarIndex {

	/**
	 * The calendar trigger node type.
	 *
	 * @var string
	 */
	public const NODE_TYPE = 'openregister.trigger-calendar';

	/**
	 * The calendar triggers read in this request.
	 *
	 * @var list<array{flow: Flow, node: array<string, mixed>}>|null
	 */
	private ?array $triggers = null;

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface       $flows   Finds the flows holding a calendar trigger.
	 * @param FlowMomentMapper          $moments The index.
	 * @param FlowTriggerSlugsInterface $slugs   Turns an object's register and schema ids into slugs.
	 * @param FlowCalendarDue           $due     Counts when a date value comes due.
	 */
	public function __construct(
		private readonly FlowMapperInterface $flows,
		private readonly FlowMomentMapper $moments,
		private readonly FlowTriggerSlugsInterface $slugs,
		private readonly FlowCalendarDue $due,
	) {
	}//end __construct()

	/**
	 * Every calendar trigger node, with its flow, enabled or not.
	 *
	 * @return list<array{flow: Flow, node: array<string, mixed>}>
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
	 */
	public function triggers(): array {
		if ($this->triggers !== null) {
			return $this->triggers;
		}

		$triggers = [];
		foreach ($this->flows->findWithNodeType(nodeType: self::NODE_TYPE) as $flow) {
			foreach (($flow->getNodes() ?? []) as $node) {
				if (self::isTriggerNode(node: $node) === true) {
					$triggers[] = ['flow' => $flow, 'node' => $node];
				}
			}
		}

		$this->triggers = $triggers;

		return $triggers;
	}//end triggers()

	/**
	 * Whether a node is a calendar trigger with an id.
	 *
	 * @param mixed $node One node of a flow.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true array $node
	 */
	private static function isTriggerNode(mixed $node): bool {
		return is_array($node) === true && ($node['type'] ?? null) === self::NODE_TYPE && trim((string)($node['id'] ?? '')) !== '';
	}//end isTriggerNode()

	/**
	 * Place a saved record's moment on every calendar trigger of its schema.
	 *
	 * @param ObjectEntity $object The created or updated record.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#scenario-a-moved-end-date-moves-the-reminder
	 */
	public function index(ObjectEntity $object): void {
		$uuid = (string)$object->getUuid();
		if ($uuid === '') {
			return;
		}

		$scope = $this->scopeOf(object: $object);
		foreach ($this->triggers() as $trigger) {
			if (self::watches(config: (array)($trigger['node']['config'] ?? []), scope: $scope) === false) {
				continue;
			}

			$this->place(placement: new FlowCalendarPlacement(flow: $trigger['flow'], node: $trigger['node'], objectUuid: $uuid, data: $object->getObject()));
		}
	}//end index()

	/**
	 * Every identifier of the object's register and schema.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array{register: array<int, string>, schema: array<int, string>} The identifiers.
	 */
	private function scopeOf(ObjectEntity $object): array {
		return [
			'register' => $this->identifiersOf(identifier: (string)$object->getRegister(), kind: 'register'),
			'schema'   => $this->identifiersOf(identifier: (string)$object->getSchema(), kind: 'schema'),
		];
	}//end scopeOf()

	/**
	 * Whether a calendar trigger watches the object's register and schema.
	 *
	 * @param array                                                          $config The trigger node's config.
	 * @param array{register: array<int, string>, schema: array<int, string>} $scope  Every identifier of the object's register and schema.
	 *
	 * @return bool True when both match.
	 */
	private static function watches(array $config, array $scope): bool {
		return in_array(trim((string)($config['register'] ?? '')), $scope['register'], true) === true
			&& in_array(trim((string)($config['schema'] ?? '')), $scope['schema'], true) === true;
	}//end watches()

	/**
	 * Remove a deleted record's moments.
	 *
	 * @param string $objectUuid The record.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#scenario-a-cleared-date-or-a-deleted-record-cancels-the-run
	 */
	public function remove(string $objectUuid): void {
		if ($objectUuid === '') {
			return;
		}

		$this->moments->deleteForObject(objectUuid: $objectUuid);
	}//end remove()

	/**
	 * Write, move or remove one trigger's moment for one record.
	 *
	 * @param FlowCalendarPlacement $placement The flow, the trigger node, the record and its data.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
	 */
	public function place(FlowCalendarPlacement $placement): void {
		$existing = $this->moments->findMoment(flowUuid: $placement->flowUuid(), nodeId: $placement->nodeId(), objectUuid: $placement->objectUuid);
		$due = $this->due->dueAt(placement: $placement);
		if ($due === null) {
			$this->forget(moment: $existing);
			return;
		}

		$wanted = $placement->momentDueAt(due: $due);
		if ($existing === null) {
			$this->moments->insert($wanted);
			return;
		}

		$this->move(moment: $existing, wanted: $wanted);
	}//end place()

	/**
	 * Remove a moment that is no longer due, when there is one.
	 *
	 * @param FlowMoment|null $moment The stored moment, or null.
	 *
	 * @return void
	 */
	private function forget(?FlowMoment $moment): void {
		if ($moment !== null) {
			$this->moments->delete($moment);
		}
	}//end forget()

	/**
	 * Move an indexed moment; a new date value makes it wait again.
	 *
	 * @param FlowMoment $moment The indexed moment.
	 * @param FlowMoment $wanted The record's date value and due moment now.
	 *
	 * @return void
	 */
	private function move(FlowMoment $moment, FlowMoment $wanted): void {
		$dateValue = $wanted->getDateValue();
		$due = $wanted->getDueAt();
		$sameDate = ($moment->getDateValue() === $dateValue);
		if ($sameDate === true && $moment->getDueAt()->getTimestamp() === $due->getTimestamp()) {
			return;
		}

		$moment->setDueAt($due);
		if ($sameDate === false) {
			self::rearm(moment: $moment, dateValue: $dateValue);
		}

		$this->moments->update($moment);
	}//end move()

	/**
	 * Give a moment a new date and make it fire again.
	 *
	 * @param FlowMoment  $moment    The moment.
	 * @param string|null $dateValue The new date value.
	 *
	 * @return void
	 */
	private static function rearm(FlowMoment $moment, ?string $dateValue): void {
		$moment->setDateValue($dateValue);
		$moment->setFiredAt(null);
		$moment->setRunUuid(null);
		$moment->setSkipped(false);
	}//end rearm()

	/**
	 * The id and the slug a trigger may name a register or schema by.
	 *
	 * @param string $identifier The object's register or schema id.
	 * @param string $kind       `register` or `schema`.
	 *
	 * @return list<string>
	 */
	private function identifiersOf(string $identifier, string $kind): array {
		$slug = match ($kind) {
			'register' => $this->slugs->registerSlug(identifier: $identifier),
			default => $this->slugs->schemaSlug(identifier: $identifier),
		};

		return array_values(array_unique(array_filter([$identifier, $slug], static fn (string $v): bool => $v !== '')));
	}//end identifiersOf()
}//end class

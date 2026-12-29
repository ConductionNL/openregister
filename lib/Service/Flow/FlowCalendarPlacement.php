<?php

/**
 * One calendar trigger's moment for one record: the flow, the trigger node, the record and its data.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMoment;
use OCA\OpenRegister\Db\FlowMomentKey;

/**
 * What FlowCalendarIndex::place() writes, moves or removes a moment for.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
 */
final class FlowCalendarPlacement {

	/**
	 * Constructor.
	 *
	 * @param Flow                 $flow       The flow.
	 * @param array<string, mixed> $node       The calendar trigger node.
	 * @param string               $objectUuid The record.
	 * @param array<string, mixed> $data       The record's data.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
	 */
	public function __construct(
		public readonly Flow $flow,
		public readonly array $node,
		public readonly string $objectUuid,
		public readonly array $data,
	) {
	}//end __construct()

	/**
	 * The trigger's config.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
	 */
	public function config(): array {
		return (array)($this->node['config'] ?? []);
	}//end config()

	/**
	 * The record's trimmed date value, or an empty string when it holds no string.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
	 */
	public function dateValue(): string {
		$value = ($this->data[(string)($this->config()['dateProperty'] ?? '')] ?? null);
		if (is_string($value) === true) {
			return trim($value);
		}

		return '';
	}//end dateValue()

	/**
	 * The flow's uuid.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
	 */
	public function flowUuid(): string {
		return (string)$this->flow->getUuid();
	}//end flowUuid()

	/**
	 * The trigger node's id.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
	 */
	public function nodeId(): string {
		return (string)$this->node['id'];
	}//end nodeId()

	/**
	 * The flow and the trigger node, as the moment index looks a moment up by.
	 *
	 * @return FlowMomentKey
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
	 */
	public function momentKey(): FlowMomentKey {
		return new FlowMomentKey(flowUuid: $this->flowUuid(), nodeId: $this->nodeId());
	}//end momentKey()

	/**
	 * A new, unsaved moment for this placement, due at the given time.
	 *
	 * @param DateTime $due When it comes due.
	 *
	 * @return FlowMoment
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
	 */
	public function momentDueAt(DateTime $due): FlowMoment {
		$moment = new FlowMoment();
		$moment->setFlowUuid($this->flowUuid());
		$moment->setNodeId($this->nodeId());
		$moment->setObjectUuid($this->objectUuid);
		$moment->setDateValue($this->dateValue());
		$moment->setDueAt($due);

		return $moment;
	}//end momentDueAt()
}//end class

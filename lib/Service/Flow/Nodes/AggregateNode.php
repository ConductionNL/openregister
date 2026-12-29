<?php

/**
 * The "Aggregate" flow node: one item per group, with reduced values.
 *
 * Groups the items a run carries by one or more fields and reduces each group
 * to one record: sums, minimums, maximums, counts, collected lists, and date
 * ranges that merge days lying at most `gapDays` apart. What a sync needs to
 * turn per-day bookings into periods, or per-booking amounts into a balance,
 * without a code step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Flow\IFlowSideEffectFree;
use UnexpectedValueException;

/**
 * Groups items and reduces each group to one item.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems and AggregateConfig::decoded() are stateless helpers over their arguments.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
 */
class AggregateNode extends LogicNodeBase implements IFlowNode, AggregateNodeInterface, IFlowNodeConfigKeys,
	IFlowNodeConfigForm, IFlowNodeTaxonomy, IFlowSideEffectFree
{
	use FormFieldsTrait;

	/**
	 * The step type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.aggregate';
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Aggregate');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Group the items by one or more fields and reduce each group to one item: sums, counts, lists and date ranges.');
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('openregister', 'app-dark.svg');
	}//end getIcon()

	/**
	 * The config vocabulary of an aggregate step.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return ['groupBy', 'reducers'];
	}//end configKeys()

	/**
	 * The fields to group on and the values to compute per group.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	#[\Override]
	public function configForm(): array {
		return [
			$this->field(field: new NodeFormField(key: 'groupBy', label: $this->l10n->t('Group by'), type: 'textarea', help: $this->l10n->t(
				'A list of fields, like ["author.accountId", "leaveType"]. Items with the same values form one group. '
				. 'Leave empty for one group of all items.'
			))),
			$this->requiredField(field: new NodeFormField(key: 'reducers', label: $this->l10n->t('Values per group'), type: 'textarea', help: $this->l10n->t(
				'An object of output field => {"op": ..., "path": ...}. op is sum, min, max, count, collect or ranges. '
				. 'ranges takes "dateField", an optional "valueField" and "gapDays", and merges days at most gapDays apart.'
			))),
		];
	}//end configForm()

	/**
	 * Reject a group list or a reducer the step cannot compute.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$config = AggregateConfig::decoded(config: $config);
		(new AggregateConfig(l10n: $this->l10n))->validate(groupBy: ($config['groupBy'] ?? []), reducers: ($config['reducers'] ?? null));
	}//end validateConfig()

	/**
	 * One item per group, in the order the groups were first seen.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The group items.
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	public function execute(FlowNodeCall $call): array {
		$config = AggregateConfig::decoded(config: $call->config);
		$this->validateConfig(config: $config);

		$aggregation = new AggregateReducers();
		$out         = [];
		foreach ($aggregation->groups(items: $call->items, groupBy: (array)($config['groupBy'] ?? [])) as $group) {
			$out[] = FlowItems::item(
				json: $aggregation->reduce(group: $group, reducers: (array)$config['reducers']),
				options: new FlowItemOptions(fromItemIndex: $group['first'])
			);
		}

		return $out;
	}//end execute()

	/**
	 * What kind of step this is. Reshapes the item stream.
	 *
	 * @return string The BPMN kind.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_SCRIPT_TASK;
	}//end getKind()
}//end class

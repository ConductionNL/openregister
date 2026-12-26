<?php

/**
 * The "Join" flow node: rejoins conditional branches into one stream.
 *
 * A routing step sends each item down one of several branches; the branches
 * meet again at a join. Its input place is shared, so every branch that runs
 * adds its items, and the engine fires the join only once no token that can
 * still reach it is left upstream ({@see \OCA\OpenRegister\Service\Flow\FlowInclusiveJoin}).
 * A branch the routing step did not take is not waited for. The step after the
 * join therefore runs once, on everything that came through, instead of once
 * per branch, and a package no longer has to copy the shared tail of a flow
 * into every branch.
 *
 * With a `key`, the records of the same item that arrive over several branches
 * (one adds a field, another adds a different one) are merged into one record;
 * the later branch wins a field both set.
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
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowFieldPath;
use OCA\OpenRegister\Service\Flow\FlowInclusiveJoin;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Flow\IFlowSideEffectFree;

/**
 * Passes on every item that reached the join, records of the same item merged.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems and FlowFieldPath are stateless helpers over their arguments.
 *
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */
class JoinNode extends LogicNodeBase implements IFlowNode, JoinNodeInterface, IFlowNodeConfigKeys,
	IFlowNodeConfigForm, IFlowNodeTaxonomy, IFlowSideEffectFree
{

	/**
	 * The step type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return FlowInclusiveJoin::NODE_TYPE;
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Join');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t(
			'Bring the branches of a route back together: waits for every branch that is still running, then continues once with all their items.'
		);
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/menu.svg');
	}//end getIcon()

	/**
	 * The config vocabulary of a join step.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return ['key', 'branchField'];
	}//end configKeys()

	/**
	 * The field that says which records belong to the same item.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function configForm(): array {
		return [
			[
				'key' => 'key',
				'label' => $this->l10n->t('Same item field'),
				'type' => 'text',
				'help' => $this->l10n->t(
					'Optional. Records that arrive over several branches with the same value here, like "case.uuid", become one record; '
						. 'the later branch wins a field both set. Empty: every item is passed on as it arrived.'
				),
			],
			MergedBranches::formField(l10n: $this->l10n),
		];
	}//end configForm()

	/**
	 * Every configuration is runnable: the key is optional.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function validateConfig(array $config): void {
	}//end validateConfig()

	/**
	 * The items every branch delivered, the records of one item merged when a key is set.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The joined items.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function execute(FlowNodeCall $call): array {
		if (trim((string)($call->config['key'] ?? '')) === '') {
			return $this->passOn(items: $call->items, config: $call->config);
		}

		return $this->mergeSameItem(items: $call->items, config: $call->config);
	}//end execute()

	/**
	 * Every item as it arrived, re-paired to its position, keeping its branch.
	 *
	 * @param array $items  The arrived items.
	 * @param array $config The step configuration (`branchField`).
	 *
	 * @return array The items.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MergedBranches::forConfig is a named constructor over the step config; there is nothing to inject.
	 */
	private function passOn(array $items, array $config): array {
		$branches = MergedBranches::forConfig(config: $config);
		$out      = [];
		foreach (array_values($items) as $index => $item) {
			$out[] = $branches->passOn(item: (array)$item, index: $index);
		}

		return $out;
	}//end passOn()

	/**
	 * Records sharing a key value merged into one, in first-arrival order.
	 *
	 * A record without a key value is never merged with another one.
	 *
	 * @param array $items  The arrived items.
	 * @param array $config The step configuration (`key`, `branchField`).
	 *
	 * @return array The joined items.
	 */
	private function mergeSameItem(array $items, array $config): array {
		$out = [];
		foreach ($this->groupsSameItem(items: $items, config: $config) as $group) {
			$out[] = $group['branches']->item(
				json: $group['json'],
				options: new FlowItemOptions(binary: $group['binary'], fromItemIndex: $group['from'])
			);
		}

		return $out;
	}//end mergeSameItem()

	/**
	 * The arrived items grouped by their key value: each group's merged
	 * record and attachments, its first index and its branches.
	 *
	 * @param array $items  The arrived items.
	 * @param array $config The step configuration (`key`, `branchField`).
	 *
	 * @return array<string, array{json: array, binary: array, from: int, branches: MergedBranches}> The groups.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowFieldPath and MergedBranches::forConfig are stateless helpers; there is nothing to inject.
	 */
	private function groupsSameItem(array $items, array $config): array {
		$key    = trim((string)($config['key'] ?? ''));
		$empty  = MergedBranches::forConfig(config: $config);
		$groups = [];
		foreach (array_values($items) as $index => $item) {
			$json  = (array)($item[FlowItems::JSON] ?? []);
			$group = self::groupOf(value: FlowFieldPath::read(json: $json, path: $key), index: $index);
			$groups[$group] ??= ['json' => [], 'binary' => [], 'from' => $index, 'branches' => $empty->fresh()];
			$groups[$group]['json']   = array_replace_recursive($groups[$group]['json'], $json);
			$groups[$group]['binary'] = array_merge($groups[$group]['binary'], (array)($item[FlowItems::BINARY] ?? []));
			$groups[$group]['branches']->add(item: (array)$item);
		}

		return $groups;
	}//end groupsSameItem()

	/**
	 * The group a record belongs to: its key value, or its own position when
	 * it has none.
	 *
	 * @param mixed $value The key value.
	 * @param int   $index The record's position.
	 *
	 * @return string The group.
	 */
	private static function groupOf(mixed $value, int $index): string {
		if (is_scalar($value) === true && (string)$value !== '') {
			return 'key:' . (string)$value;
		}

		return 'item:' . $index;
	}//end groupOf()

	/**
	 * What kind of step this is. A join: several ways in, one out.
	 *
	 * @return string The BPMN kind.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_GATEWAY;
	}//end getKind()
}//end class

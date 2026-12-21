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
		return ['key'];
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
	 */
	public function execute(FlowNodeCall $call): array {
		$key = trim((string)($call->config['key'] ?? ''));
		if ($key === '') {
			return $this->passOn(items: $call->items);
		}

		return $this->mergeSameItem(items: $call->items, key: $key);
	}//end execute()

	/**
	 * Every item as it arrived, re-paired to its position.
	 *
	 * @param array $items The arrived items.
	 *
	 * @return array The items.
	 */
	private function passOn(array $items): array {
		$out = [];
		foreach (array_values($items) as $index => $item) {
			$out[] = FlowItems::item(
				json: (array)($item[FlowItems::JSON] ?? []),
				options: new FlowItemOptions(binary: (array)($item[FlowItems::BINARY] ?? []), fromItemIndex: $index)
			);
		}

		return $out;
	}//end passOn()

	/**
	 * Records sharing a key value merged into one, in first-arrival order.
	 *
	 * A record without a key value is never merged with another one.
	 *
	 * @param array  $items The arrived items.
	 * @param string $key   The dotted path of the key.
	 *
	 * @return array The joined items.
	 */
	private function mergeSameItem(array $items, string $key): array {
		$groups = [];
		foreach (array_values($items) as $index => $item) {
			$json  = (array)($item[FlowItems::JSON] ?? []);
			$value = FlowFieldPath::read(json: $json, path: $key);
			$group = 'item:' . $index;
			if (is_scalar($value) === true && (string)$value !== '') {
				$group = 'key:' . (string)$value;
			}

			$groups[$group] ??= ['json' => [], 'binary' => [], 'from' => $index];
			$groups[$group]['json']   = array_replace_recursive($groups[$group]['json'], $json);
			$groups[$group]['binary'] = array_merge($groups[$group]['binary'], (array)($item[FlowItems::BINARY] ?? []));
		}

		$out = [];
		foreach ($groups as $group) {
			$out[] = FlowItems::item(json: $group['json'], options: new FlowItemOptions(binary: $group['binary'], fromItemIndex: $group['from']));
		}

		return $out;
	}//end mergeSameItem()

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

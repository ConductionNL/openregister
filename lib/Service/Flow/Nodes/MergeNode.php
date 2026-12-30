<?php

/**
 * Combines the item lists arriving from several branches into one.
 *
 * A Merge sits at a join: an edge whose `from` names several nodes. The Petri
 * net already holds the transition until every one of those branches has
 * arrived — so "wait for all" is the default, done by the engine, and this node
 * decides only HOW to combine what arrived. By the time `execute()` runs, the
 * engine has concatenated every incoming branch's items into `$items`, in the
 * branches' declared order.
 *
 * Modes:
 *  - `append` (default) — keep them all, in order. The concatenation the engine
 *    already produced; this is a pass-through.
 *  - `mergeByKey` — group items that share a value under `key`, and shallow-merge
 *    each group's records into one. The later branch wins a field collision,
 *    which matches "enrich the record as it flows through".
 *  - `unique` — drop later items whose `key` value was already seen, keeping the
 *    first. Deduplication across branches.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-merge/spec.md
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
 * Merges branch item lists — append, merge-by-key, or unique.
 */
class MergeNode extends LogicNodeBase implements IFlowNode, MergeNodeInterface, IFlowNodeConfigKeys,
	IFlowNodeConfigForm, IFlowNodeTaxonomy, IFlowSideEffectFree
{
	use FormFieldsTrait;

	/**
	 * The modes this node understands.
	 *
	 * @var array<int, string>
	 */
	private const MODES = ['append', 'mergeByKey', 'unique'];

	/**
	 * The step type.
	 *
	 * @return string The id.
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.merge';
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Merge');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Combine the items arriving from several branches into one list.');
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/menu.svg');
	}//end getIcon()

	/**
	 * The config vocabulary of a merge step.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return ['mode', 'key', 'branchField'];
	}//end configKeys()

	/**
	 * How the arriving branches are combined, and the field they are matched on.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MergedBranches::formField is a stateless helper over its arguments; there is nothing to inject.
	 */
	#[\Override]
	public function configForm(): array {
		return [
			$this->field(field: new NodeFormField(key: 'mode', label: $this->l10n->t('How to combine'), type: 'text', help: $this->l10n->t(
				'"append" keeps every item in branch order (the default), "mergeByKey" joins '
				. 'the items that share a key into one, "unique" keeps only the first item per key.'
			))),
			$this->field(field: new NodeFormField(key: 'key', label: $this->l10n->t('Key field'), type: 'text', help: $this->l10n->t(
				'The field items are matched on. Needed for '
				. '"mergeByKey" and "unique"; when two branches set the same field, the later branch wins.'
			))),
			MergedBranches::formField(l10n: $this->l10n),
		];
	}//end configForm()

	/**
	 * Reject an unknown mode, or a keyed mode with no key.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the mode is unknown or a key is missing.
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$mode = (string)($config['mode'] ?? 'append');
		if (in_array($mode, self::MODES, true) === false) {
			throw new UnexpectedValueException(
				$this->l10n->t('Unknown merge mode. Use append, mergeByKey or unique.')
			);
		}

		if (($mode === 'mergeByKey' || $mode === 'unique') && trim((string)($config['key'] ?? '')) === '') {
			throw new UnexpectedValueException($this->l10n->t('This merge mode needs a key field.'));
		}

	}//end validateConfig()

	/**
	 * Combine the already-concatenated branch items.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The combined items.
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		$config = $call->config;
		return $this->merged(items: $items, config: $config);
	}//end execute()

	/**
	 * The items combined the way the configured mode says.
	 *
	 * @param array $items  The input items.
	 * @param array $config The step configuration.
	 *
	 * @return array The combined items.
	 */
	private function merged(array $items, array $config): array {
		return match ((string)($config['mode'] ?? 'append')) {
			'mergeByKey' => $this->mergeByKey(items: $items, config: $config),
			'unique' => $this->unique(items: $items, config: $config),
			default => $this->append(items: $items, config: $config),
		};
	}//end merged()

	/**
	 * Append: the engine already concatenated the branches; re-pair each
	 * item to its own position so provenance stays intact, keeping its branch.
	 *
	 * @param array $items  The input items.
	 * @param array $config The step configuration (`branchField`).
	 *
	 * @return array The items, re-paired.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MergedBranches::forConfig is a named constructor over the step config; there is nothing to inject.
	 */
	private function append(array $items, array $config): array {
		$branches = MergedBranches::forConfig(config: $config);
		$out      = [];
		foreach (array_values($items) as $index => $item) {
			$out[] = $branches->passOn(item: (array)$item, index: $index);
		}

		return $out;
	}//end append()

	/**
	 * Group items by their `key` value and shallow-merge each group's records.
	 *
	 * @param array $items  The input items.
	 * @param array $config The step configuration (`key`, `branchField`).
	 *
	 * @return array<int, array> One item per distinct key value.
	 *
	 * @spec openspec/specs/flow-merge/spec.md
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	private function mergeByKey(array $items, array $config): array {
		$out = [];
		foreach ($this->groupsByKey(items: $items, config: $config) as $group) {
			$out[] = $group['branches']->item(json: $group['json'], options: new FlowItemOptions(binary: [], fromItemIndex: $group['from']));
		}

		return $out;
	}//end mergeByKey()

	/**
	 * The items grouped by their `key` value, in first-seen order: each
	 * group's merged record, its first index and its branches.
	 *
	 * A later branch's fields win the collision: enrichment as the record
	 * flows through.
	 *
	 * @param array $items  The input items.
	 * @param array $config The step configuration (`key`, `branchField`).
	 *
	 * @return array<string, array{json: array, from: int, branches: MergedBranches}> The groups.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MergedBranches::forConfig is a named constructor over the step config; there is nothing to inject.
	 */
	private function groupsByKey(array $items, array $config): array {
		$key    = (string)($config['key'] ?? '');
		$empty  = MergedBranches::forConfig(config: $config);
		$groups = [];
		foreach (array_values($items) as $index => $item) {
			$json  = (array)($item[FlowItems::JSON] ?? []);
			$value = (string)($json[$key] ?? '');
			$groups[$value] ??= ['json' => [], 'from' => $index, 'branches' => $empty->fresh()];
			$groups[$value]['json'] = array_merge($groups[$value]['json'], $json);
			$groups[$value]['branches']->add(item: (array)$item);
		}

		return $groups;
	}//end groupsByKey()

	/**
	 * Keep the first item for each distinct `key` value; drop later duplicates.
	 *
	 * @param array $items  The input items.
	 * @param array $config The step configuration (`key`, `branchField`).
	 *
	 * @return array<int, array> The deduplicated items.
	 *
	 * @spec openspec/specs/flow-merge/spec.md
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MergedBranches::forConfig is a named constructor over the step config; there is nothing to inject.
	 */
	private function unique(array $items, array $config): array {
		$key      = (string)($config['key'] ?? '');
		$branches = MergedBranches::forConfig(config: $config);
		$seen     = [];
		$out      = [];
		foreach (array_values($items) as $index => $item) {
			$value = (string)(((array)($item[FlowItems::JSON] ?? []))[$key] ?? '');
			if (isset($seen[$value]) === false) {
				$seen[$value] = true;
				$out[]        = $branches->passOn(item: (array)$item, index: $index);
			}
		}

		return $out;
	}//end unique()

	/**
	 * What kind of step this is. A join: several ways in, one out.
	 *
	 * @return string The BPMN kind.
	 *
	 * @spec openspec/specs/flow-node-taxonomy/spec.md#requirement-a-node-declares-a-semantic-kind-drawn-from-bpmn
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_GATEWAY;

	}//end getKind()
}//end class

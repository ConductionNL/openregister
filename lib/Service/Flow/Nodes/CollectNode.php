<?php

/**
 * The "Collect" flow node: the whole item stream as one item.
 *
 * Most steps work item by item. Some work needs the set: one request with
 * every id, one note listing every change, one write of a summary. Collect
 * gathers the records that reach it into a list on a single item, or one item
 * per group with `groupBy`. A cap bounds the list, so a stream that is far
 * larger than expected fails the step (or, on request, is cut off and marked
 * as such) instead of building an item nobody can handle.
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
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Flow\IFlowSideEffectFree;
use RuntimeException;
use UnexpectedValueException;

/**
 * Gathers the records of every item into one item, or one item per group.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems and FlowFieldPath are stateless helpers over their arguments.
 *
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */
class CollectNode extends LogicNodeBase implements IFlowNode, CollectNodeInterface, IFlowNodeConfigKeys,
	IFlowNodeConfigForm, IFlowNodeTaxonomy, IFlowSideEffectFree
{

	/**
	 * What happens when a list would grow past the cap.
	 *
	 * @var array<int, string>
	 */
	public const ON_CAP = ['fail', 'truncate'];

	/**
	 * The field the list goes in when none is configured.
	 */
	private const DEFAULT_INTO = 'items';

	/**
	 * The step type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.collect';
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
		return $this->l10n->t('Collect');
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
		return $this->l10n->t('Gather all items into one item with a list, or one item per group.');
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
		return $this->urls->imagePath('openregister', 'app-dark.svg');
	}//end getIcon()

	/**
	 * The config vocabulary of a collect step.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return ['into', 'groupBy', 'cap', 'onCap', 'emitEmpty'];
	}//end configKeys()

	/**
	 * Where the list goes, what it groups on and how large it may grow.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function configForm(): array {
		return [$this->intoField(), $this->groupByField(), $this->capField(), $this->onCapField(), $this->emitEmptyField()];
	}//end configForm()

	/**
	 * The field of the new item that holds the list.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function intoField(): array {
		return [
			'key' => 'into',
			'label' => $this->l10n->t('List field'),
			'type' => 'text',
			'help' => $this->l10n->t('The field of the new item that holds the list. Defaults to "items".'),
		];
	}//end intoField()

	/**
	 * The field whose value makes one item per group.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function groupByField(): array {
		return [
			'key' => 'groupBy',
			'label' => $this->l10n->t('Group by'),
			'type' => 'text',
			'help' => $this->l10n->t(
				'Optional. One item per value of this field, like "project.key"; the value is in "key". Items without a value are left out.'
			),
		];
	}//end groupByField()

	/**
	 * The most records one list may hold.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function capField(): array {
		return [
			'key' => 'cap',
			'label' => $this->l10n->t('Cap'),
			'type' => 'number',
			'help' => $this->l10n->t('Optional. The most records one list may hold.'),
		];
	}//end capField()

	/**
	 * What happens past the cap.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function onCapField(): array {
		return [
			'key' => 'onCap',
			'label' => $this->l10n->t('Past the cap'),
			'type' => 'select',
			'options' => [
				['value' => 'fail', 'label' => $this->l10n->t('Fail the step (default)')],
				['value' => 'truncate', 'label' => $this->l10n->t('Keep the first records and mark the list as truncated')],
			],
		];
	}//end onCapField()

	/**
	 * Whether no item arriving still emits an empty list.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function emitEmptyField(): array {
		return [
			'key' => 'emitEmpty',
			'label' => $this->l10n->t('Emit an empty list'),
			'type' => 'boolean',
			'help' => $this->l10n->t(
				'Without groups: when no item arrives, still emit one item with an empty list. Off by default, so nothing arriving runs nothing.'
			),
		];
	}//end emitEmptyField()

	/**
	 * Reject a cap that is not a positive whole number, or an unknown cap policy.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		if (self::isValidCap(cap: ($config['cap'] ?? null)) === false) {
			throw new UnexpectedValueException($this->l10n->t('"cap" is a whole number of at least 1.'));
		}

		if (in_array((string)($config['onCap'] ?? 'fail'), self::ON_CAP, true) === false) {
			throw new UnexpectedValueException($this->l10n->t('"onCap" is one of: %s.', [implode(', ', self::ON_CAP)]));
		}

		if (array_key_exists('emitEmpty', $config) === true && is_bool($config['emitEmpty']) === false) {
			throw new UnexpectedValueException($this->l10n->t('"emitEmpty" is true or false.'));
		}
	}//end validateConfig()

	/**
	 * Whether a cap is absent or a whole number of at least 1.
	 *
	 * @param mixed $cap The configured cap.
	 *
	 * @return bool True when the cap can be used.
	 */
	private static function isValidCap(mixed $cap): bool {
		return $cap === null || $cap === '' || (filter_var($cap, FILTER_VALIDATE_INT) !== false && (int)$cap >= 1);
	}//end isValidCap()

	/**
	 * One item with every record, or one item per group.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The collected items.
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run.
	 * @throws RuntimeException         When a list grows past the cap and `onCap` is `fail`.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	public function execute(FlowNodeCall $call): array {
		$config = $call->config;
		$this->validateConfig(config: $config);

		$groupBy = trim((string)($config['groupBy'] ?? ''));
		$groups  = $this->groupsOf(call: $call, groupBy: $groupBy);

		$out = [];
		foreach ($groups as $group) {
			$json = $this->collected(records: $group['records'], config: $config);
			if ($groupBy !== '') {
				$json = ['key' => $group['key']] + $json;
			}

			$out[] = FlowItems::item(json: $json, options: new FlowItemOptions(fromItemIndex: $group['from']));
		}

		return $out;
	}//end execute()

	/**
	 * The groups to emit: one empty group when nothing arrived, no groupBy is set and `emitEmpty` is on.
	 *
	 * @param FlowNodeCall $call    The input items and the step configuration.
	 * @param string       $groupBy The field to group by, or '' for one group.
	 *
	 * @return array<string, array{key: mixed, records: array<int, array>, from: int}> The groups.
	 */
	private function groupsOf(FlowNodeCall $call, string $groupBy): array {
		$groups = $this->groups(items: $call->items, groupBy: $groupBy);
		if ($groups === [] && $groupBy === '' && ($call->config['emitEmpty'] ?? false) === true) {
			$groups = ['' => ['key' => null, 'records' => [], 'from' => 0]];
		}

		return $groups;
	}//end groupsOf()

	/**
	 * The records by group, in first-seen order; a single group without groupBy.
	 *
	 * @param array  $items   The items.
	 * @param string $groupBy The dotted group path, or empty for one group.
	 *
	 * @return array<string, array{key: mixed, records: array<int, array>, from: int}> The groups.
	 */
	private function groups(array $items, string $groupBy): array {
		$groups = [];
		foreach (array_values($items) as $index => $item) {
			$json = (array)($item[FlowItems::JSON] ?? []);
			$key  = self::groupKey(json: $json, groupBy: $groupBy);
			if ($key === false) {
				continue;
			}

			$hash = (string)$key;
			$groups[$hash] ??= ['key' => $key, 'records' => [], 'from' => $index];
			$groups[$hash]['records'][] = $json;
		}

		return $groups;
	}//end groups()

	/**
	 * The value an item is grouped on: null when there is no group-by field, false when the item has no usable value.
	 *
	 * @param array<string, mixed> $json    The item.
	 * @param string               $groupBy The dotted group-by path, or empty.
	 *
	 * @return bool|int|float|string|null The key, or false to skip the item.
	 */
	private static function groupKey(array $json, string $groupBy): bool|int|float|string|null {
		if ($groupBy === '') {
			return null;
		}

		$key = FlowFieldPath::read(json: $json, path: $groupBy);
		if (is_scalar($key) === false || (string)$key === '') {
			return false;
		}

		return $key;
	}//end groupKey()

	/**
	 * One group's list, its count, and whether the cap cut it off.
	 *
	 * @param array<int, array> $records The group's records.
	 * @param array             $config  The validated configuration.
	 *
	 * @return array<string, mixed> The collected record.
	 *
	 * @throws RuntimeException When the list is past the cap and `onCap` is `fail`.
	 */
	private function collected(array $records, array $config): array {
		$into  = self::intoKey(config: $config);
		$total = count($records);
		$cap   = $this->cap(config: $config);
		if ($cap === null || $total <= $cap) {
			return [$into => $records, 'count' => $total];
		}

		$this->refuseOverCap(config: $config, sizes: [$total, $cap]);
		return [
			$into       => array_slice($records, 0, $cap),
			'count'     => $cap,
			'total'     => $total,
			'truncated' => true,
		];
	}//end collected()

	/**
	 * The output field the list goes under.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return string The `into` field, or the default.
	 */
	private static function intoKey(array $config): string {
		$into = trim((string)($config['into'] ?? ''));
		if ($into === '') {
			return self::DEFAULT_INTO;
		}

		return $into;
	}//end intoKey()

	/**
	 * Refuse a list over the cap unless the step is told to truncate it.
	 *
	 * @param array<string, mixed>  $config The step configuration.
	 * @param array{0: int, 1: int} $sizes  The record count and the cap.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When `onCap` is `fail`, the default.
	 */
	private function refuseOverCap(array $config, array $sizes): void {
		if ((string)($config['onCap'] ?? 'fail') === 'fail') {
			throw new RuntimeException(
				$this->l10n->t('The collect step refused to build a list of %1$d records: the cap is %2$d.', $sizes)
			);
		}
	}//end refuseOverCap()

	/**
	 * The configured cap, or null for none.
	 *
	 * @param array $config The validated configuration.
	 *
	 * @return int|null The cap.
	 */
	private function cap(array $config): ?int {
		$cap = ($config['cap'] ?? null);
		if ($cap === null || $cap === '') {
			return null;
		}

		return (int)$cap;
	}//end cap()

	/**
	 * What kind of step this is. Narrows the item stream.
	 *
	 * @return string The BPMN kind.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_SCRIPT_TASK;
	}//end getKind()
}//end class

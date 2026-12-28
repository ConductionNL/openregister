<?php

/**
 * The "Anti-join" flow node: the items of one side that the other side lacks.
 *
 * A reconcile compares two sets: what a source still has and what the register
 * holds. The items of both sets arrive at this step as one list (a merge of two
 * branches concatenates them), and a side field on each item says which set it
 * belongs to. The step emits the left items whose key has no match among the
 * right items, or, on request, the ones that do, or all left items marked.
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
 * Emits the left items without (or with) a right match on a key.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems and FlowFieldPath are stateless helpers over their arguments.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
 */
class AntiJoinNode extends LogicNodeBase implements IFlowNode, AntiJoinNodeInterface, IFlowNodeConfigKeys,
	IFlowNodeConfigForm, IFlowNodeTaxonomy, IFlowSideEffectFree
{

	/**
	 * What the step emits.
	 *
	 * @var array<int, string>
	 */
	public const EMITS = ['unmatched', 'matched', 'all'];

	/**
	 * The step type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.anti-join';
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
		return $this->l10n->t('Anti-join');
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
		return $this->l10n->t('Keep the items of one side that have no match on the other side, for example records a source no longer has.');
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
	 * The config vocabulary of an anti-join step.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return ['sideField', 'rightValue', 'leftKey', 'rightKey', 'emit', 'matchedField', 'refuseEmptyRight'];
	}//end configKeys()

	/**
	 * Which field tells the sides apart, the keys they match on, and what to emit.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	#[\Override]
	public function configForm(): array {
		return [...$this->sideFields(), ...$this->keyFields(), $this->emitField(), $this->matchedField(), $this->refuseEmptyRightField()];
	}//end configForm()

	/**
	 * The fields that split the items into a left and a right side.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function sideFields(): array {
		return [
			$this->textField(
				key: 'sideField',
				label: $this->l10n->t('Side field')
			) + ['help' => $this->l10n->t('Optional. The field that says which side an item is on, like "side". Empty: the branch it came from.')],
			$this->textField(
				key: 'rightValue',
				label: $this->l10n->t('Right side value')
			) + [
				'help'     => $this->l10n->t('Items whose side field (or branch) holds this value form the right side. Every other item is on the left side.'),
				'required' => true,
			],
		];
	}//end sideFields()

	/**
	 * The fields that name what a left and a right item match on.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function keyFields(): array {
		return [
			$this->textField(
				key: 'leftKey',
				label: $this->l10n->t('Left key')
			) + ['help' => $this->l10n->t('The field of a left item to match on, like "externalId".'), 'required' => true],
			$this->textField(
				key: 'rightKey',
				label: $this->l10n->t('Right key')
			) + ['help' => $this->l10n->t('The field of a right item to match on. Defaults to the left key.')],
		];
	}//end keyFields()

	/**
	 * The field set to true or false on each item with "all".
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function matchedField(): array {
		return $this->textField(
			key: 'matchedField',
			label: $this->l10n->t('Match field')
		) + ['help' => $this->l10n->t('With "all": the field that is set to true or false on each item. Defaults to "matched".')];
	}//end matchedField()

	/**
	 * The switch that fails the step when no right item arrives.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function refuseEmptyRightField(): array {
		return [
			'key' => 'refuseEmptyRight',
			'label' => $this->l10n->t('Refuse an empty right side'),
			'type' => 'boolean',
			'help' => $this->l10n->t(
				'Fail the step when no right item arrives, so a source read that returned nothing never marks every left item as missing.'
			),
		];
	}//end refuseEmptyRightField()

	/**
	 * A text field of the form; the caller adds its help text.
	 *
	 * @param string $key   The config key.
	 * @param string $label The label.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function textField(string $key, string $label): array {
		return ['key' => $key, 'label' => $label, 'type' => 'text'];
	}//end textField()

	/**
	 * The form field choosing what the step emits.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function emitField(): array {
		return [
			'key' => 'emit',
			'label' => $this->l10n->t('Emit'),
			'type' => 'select',
			'options' => [
				['value' => 'unmatched', 'label' => $this->l10n->t('Left items without a match (default)')],
				['value' => 'matched', 'label' => $this->l10n->t('Left items with a match')],
				['value' => 'all', 'label' => $this->l10n->t('All left items, marked')],
			],
		];
	}//end emitField()

	/**
	 * Reject a step that cannot tell the sides apart or names no key.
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
		$this->validateSides(config: $config);

		if (array_key_exists('refuseEmptyRight', $config) === true && is_bool($config['refuseEmptyRight']) === false) {
			throw new UnexpectedValueException($this->l10n->t('"refuseEmptyRight" is true or false.'));
		}

		if (in_array((string)($config['emit'] ?? 'unmatched'), self::EMITS, true) === false) {
			throw new UnexpectedValueException($this->l10n->t('"emit" is one of: %s.', [implode(', ', self::EMITS)]));
		}
	}//end validateConfig()

	/**
	 * Reject a step without a left key or a right side value.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When either is missing.
	 */
	private function validateSides(array $config): void {
		if (trim((string)($config['leftKey'] ?? '')) === '') {
			throw new UnexpectedValueException($this->l10n->t('An anti-join step needs "%s".', ['leftKey']));
		}

		if (is_scalar($config['rightValue'] ?? null) === false) {
			throw new UnexpectedValueException($this->l10n->t('An anti-join step needs "rightValue": the side field value of the right items.'));
		}
	}//end validateSides()

	/**
	 * The left items, filtered or marked by whether the right side has their key.
	 *
	 * A left item without a key value never matches. The right items are not emitted.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The emitted items.
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run.
	 * @throws RuntimeException         When the right side is empty and `refuseEmptyRight` is true.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	public function execute(FlowNodeCall $call): array {
		$config = $call->config;
		$this->validateConfig(config: $config);

		[$left, $rightKeys, $rightCount] = $this->sides(items: $call->items, config: $config);
		$this->refuseEmptyRight(config: $config, counts: ['left' => count($left), 'right' => $rightCount]);
		return $this->emitted(left: $left, plan: self::emitPlan(config: $config, rightKeys: $rightKeys));
	}//end execute()

	/**
	 * Fail the step when the right side is empty and the configuration refuses that.
	 *
	 * An empty right side makes every left item unmatched. When the right side is
	 * what a source still has, that reads as "the source lost everything", which
	 * is far more often a read that returned nothing than the truth.
	 *
	 * @param array                        $config The validated configuration.
	 * @param array{left: int, right: int} $counts The number of left items and of right items.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the right side is empty and `refuseEmptyRight` is true.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	private function refuseEmptyRight(array $config, array $counts): void {
		if ($counts['right'] > 0 || ($config['refuseEmptyRight'] ?? false) !== true) {
			return;
		}

		throw new RuntimeException(
			$this->l10n->t(
				'The anti-join refused to run: no right item (side field "%1$s" = "%2$s") arrived, '
					. 'so all %3$d left items would count as missing. Check the step that reads the right side.',
				[self::orDefault(value: ($config['sideField'] ?? ''), default: 'branch'), (string)$config['rightValue'], $counts['left']]
			)
		);
	}//end refuseEmptyRight()

	/**
	 * The left records by item index, the set of right keys and the number of right items.
	 *
	 * @param array $items  The items.
	 * @param array $config The validated configuration.
	 *
	 * @return array{0: array<int, array>, 1: array<string, true>, 2: int} The left records, the right keys and the right count.
	 */
	private function sides(array $items, array $config): array {
		$left  = [];
		$right = [];
		foreach (array_values($items) as $index => $item) {
			$json = (array)($item[FlowItems::JSON] ?? []);
			if (self::isRight(item: (array)$item, config: $config) === true) {
				$right[] = $json;
				continue;
			}

			$left[$index] = $json;
		}

		return [$left, self::rightKeys(right: $right, config: $config), count($right)];
	}//end sides()

	/**
	 * Whether an item belongs to the right side.
	 *
	 * @param array<string, mixed> $item   The item.
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return bool True when its side value is the configured right value.
	 */
	private static function isRight(array $item, array $config): bool {
		$side = self::sideOf(item: $item, sideField: trim((string)($config['sideField'] ?? '')));
		return is_scalar($side) === true && (string)$side === (string)$config['rightValue'];
	}//end isRight()

	/**
	 * The join keys the right side carries, as a set.
	 *
	 * @param array<int, array<string, mixed>> $right  The right-side items' JSON.
	 * @param array<string, mixed>             $config The step configuration.
	 *
	 * @return array<string, true> The keys.
	 */
	private static function rightKeys(array $right, array $config): array {
		$rightKey = self::orDefault(value: ($config['rightKey'] ?? ''), default: trim((string)$config['leftKey']));
		$keys     = [];
		foreach ($right as $json) {
			$key = self::keyOf(json: $json, path: $rightKey);
			if ($key !== null) {
				$keys[$key] = true;
			}
		}

		return $keys;
	}//end rightKeys()

	/**
	 * What to emit and how to mark it.
	 *
	 * @param array<string, mixed> $config    The step configuration.
	 * @param array<string, true>  $rightKeys The join keys of the right side.
	 *
	 * @return array{emit: string, mark: string, leftKey: string, rightKeys: array<string, true>} The plan.
	 */
	private static function emitPlan(array $config, array $rightKeys): array {
		return [
			'emit'      => (string)($config['emit'] ?? 'unmatched'),
			'mark'      => self::orDefault(value: ($config['matchedField'] ?? ''), default: 'matched'),
			'leftKey'   => trim((string)$config['leftKey']),
			'rightKeys' => $rightKeys,
		];
	}//end emitPlan()

	/**
	 * The left items the plan emits: the unmatched, the matched, or all of them marked.
	 *
	 * @param array<int, array<string, mixed>>                                                  $left The left-side items' JSON, by input index.
	 * @param array{emit: string, mark: string, leftKey: string, rightKeys: array<string, true>} $plan What to emit.
	 *
	 * @return array<int, array<string, mixed>> The output items.
	 */
	private function emitted(array $left, array $plan): array {
		$emit = $plan['emit'];
		$out  = [];
		foreach ($left as $index => $json) {
			$matched = isset($plan['rightKeys'][self::keyOf(json: $json, path: $plan['leftKey']) ?? "\0none"]);
			if ($emit === 'all') {
				$json[$plan['mark']] = $matched;
			}

			if ($emit === 'all' || ($emit === 'matched') === $matched) {
				$out[] = FlowItems::item(json: $json, options: new FlowItemOptions(fromItemIndex: $index));
			}
		}

		return $out;
	}//end emitted()

	/**
	 * The side an item is on: its side field, or, without one, the branch it
	 * arrived over at the merge before this step.
	 *
	 * @param array  $item      The item.
	 * @param string $sideField The side field, or '' for the branch.
	 *
	 * @return mixed The side.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	private static function sideOf(array $item, string $sideField): mixed {
		if ($sideField === '') {
			return FlowItems::branchOf(member: $item);
		}

		return FlowFieldPath::read(json: (array)($item[FlowItems::JSON] ?? []), path: $sideField);
	}//end sideOf()

	/**
	 * A configured name, trimmed, or the default when it is blank.
	 *
	 * @param mixed  $value   The configured value.
	 * @param string $default The default.
	 *
	 * @return string The name.
	 */
	private static function orDefault(mixed $value, string $default): string {
		$name = trim((string)$value);
		if ($name === '') {
			return $default;
		}

		return $name;
	}//end orDefault()

	/**
	 * The key of a record as a string, or null when it has none.
	 *
	 * @param array  $json The record.
	 * @param string $path The key path.
	 *
	 * @return string|null The key.
	 */
	private static function keyOf(array $json, string $path): ?string {
		$value = FlowFieldPath::read(json: $json, path: $path);
		if (is_scalar($value) === false || (string)$value === '') {
			return null;
		}

		return (string)$value;
	}//end keyOf()

	/**
	 * What kind of step this is. Narrows the item stream.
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

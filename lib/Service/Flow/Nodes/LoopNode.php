<?php

/**
 * Splits an item list into fixed-size batches.
 *
 * A node already acts once per item, so "loop over items" is not needed to
 * process a collection — that is the item model's whole point. What a batch
 * node IS for: a downstream step that must be handed a bounded slice at a time
 * (an API with a page limit, a bulk write with a max payload). This node takes
 * the item list and emits one item per batch, each carrying its slice under
 * `items`, so the next step sees N batch-items instead of one long list.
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
use OCP\IL10N;
use OCP\IURLGenerator;
use UnexpectedValueException;

/**
 * Batches an item list into slices of a configured size.
 */
class LoopNode extends ObjectNodeBase implements IFlowNode, LoopNodeInterface, IFlowNodeConfigKeys, IFlowNodeTaxonomy, IFlowNodeConfigForm {
	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations.
	 * @param IURLGenerator $urls For the palette icon.
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly IURLGenerator $urls,
	) {

	}//end __construct()

	/**
	 * The step type.
	 *
	 * @return string The id.
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.batch';
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Batch items');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Split the items into fixed-size batches for a step that needs them a slice at a time.');
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/play-next.svg');
	}//end getIcon()

	/**
	 * The config vocabulary of a loop step.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return ['batchSize'];
	}//end configKeys()

	/**
	 * The batch size of a batch step.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-node-config-forms/tasks.md
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	#[\Override]
	public function configForm(): array {
		return [
			[
				'key' => 'batchSize',
				'label' => $this->l10n->t('Batch size'),
				'type' => 'number',
				'help' => $this->l10n->t(
					'How many items each batch carries under "items". The next step runs once per batch instead of once '
						. 'per item.'
				),
				'required' => true,
			],
		];
	}//end configForm()

	/**
	 * Reject a non-positive batch size.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the batch size is not a positive integer.
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$size = (int)($config['batchSize'] ?? 0);
		if ($size < 1) {
			throw new UnexpectedValueException($this->l10n->t('A loop needs a batch size of one or more.'));
		}

	}//end validateConfig()

	/**
	 * Emit one item per batch.
	 *
	 * Each output item carries `batchIndex`, `batchCount` and the slice under
	 * `items`, so a downstream step can act on the slice and know where it is in
	 * the sequence. An empty input yields no batches, which ends the branch.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array One item per batch.
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		$config = $call->config;
		return $this->batched(items: $items, size: max(1, (int)($config['batchSize'] ?? 1)));
	}//end execute()

	/**
	 * One item per batch of `size` input items, each carrying its batch's records.
	 *
	 * @param array   $items The input items.
	 * @param integer $size  The batch size, at least 1.
	 *
	 * @return array One item per batch; none for no input.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function batched(array $items, int $size): array {
		$batches = array_chunk($items, $size);
		$out     = [];
		foreach ($batches as $batchIndex => $batch) {
			$out[] = FlowItems::item(
				json: [
					'batchIndex' => $batchIndex,
					'batchCount' => count($batches),
					'items' => self::jsonOf(items: $batch),
				],
				options: new FlowItemOptions(binary: [], fromItemIndex: ($batchIndex * $size))
			);
		}

		return $out;
	}//end batched()

	/**
	 * The JSON of each item, without its binary.
	 *
	 * @param array<int, array<string, mixed>> $items The items.
	 *
	 * @return array<int, array<string, mixed>> Their JSON, in order.
	 */
	private static function jsonOf(array $items): array {
		return array_map(
			static function (array $item): array {
				return (array)($item[FlowItems::JSON] ?? []);
			},
			$items
		);
	}//end jsonOf()
}//end class

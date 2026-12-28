<?php

/**
 * Runs a stored mapping over the item list.
 *
 * The engine had fifteen node types and none of them transformed data, so any
 * flow that needed to reshape a payload had to route it out to an endpoint rule
 * and back. That is the whole reason an integration ended up expressed as an
 * endpoint chain rather than a flow: not because endpoints fitted better, but
 * because the flow engine could not map.
 *
 * The mapping is applied PER ITEM, so one authored mapping reshapes a whole
 * collection without the author drawing a loop — the same shape as FilterNode.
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
 * @spec openspec/specs/flow-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingRunnerInterface;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCP\IL10N;
use OCP\IURLGenerator;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Transforms the item list through a stored mapping.
 *
 * @spec openspec/specs/flow-mapping/spec.md#requirement-a-flow-can-transform-data-mid-walk
 */
class MapNode extends LogicNodeBase implements IFlowNode, MapNodeInterface, IFlowNodeConfigKeys, IFlowNodeTaxonomy, IFlowNodeConfigForm {
	/**
	 * Finds the mapping a step names by id, uuid, slug or reference.
	 *
	 * @var MapNodeMappingResolver
	 */
	private readonly MapNodeMappingResolver $resolver;

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations.
	 * @param IURLGenerator $urls For the palette icon.
	 * @param MappingRunnerInterface $mappings Evaluates the mapping.
	 * @param MappingLookupInterface $mapper Resolves the mapping by id, uuid or slug.
	 */
	public function __construct(
		IL10N $l10n,
		IURLGenerator $urls,
		private readonly MappingRunnerInterface $mappings,
		MappingLookupInterface $mapper,
	) {
		parent::__construct(l10n: $l10n, urls: $urls);
		$this->resolver = new MapNodeMappingResolver(mapper: $mapper);
	}//end __construct()

	/**
	 * The step type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.map';
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Map');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Reshape each item through a stored mapping.');
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/rename.svg');
	}//end getIcon()

	/**
	 * The config vocabulary of a map step.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return ['mapping'];
	}//end configKeys()

	/**
	 * The mapping each item is reshaped through.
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
				'key' => 'mapping',
				'label' => $this->l10n->t('Mapping'),
				'type' => 'text',
				'help' => $this->l10n->t(
					'The id, uuid or reference of a stored mapping. Each item is run through it; a mapping that cannot be '
						. 'found fails the step.'
				),
				'required' => true,
			],
		];
	}//end configForm()

	/**
	 * Reject a map step that names no mapping.
	 *
	 * A map with no mapping would pass every item through untouched — a step
	 * that does nothing while looking like it does something, which is the
	 * failure this whole programme exists to remove.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When no mapping is named.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$mapping = trim((string)($config['mapping'] ?? ''));
		if ($mapping === '') {
			throw new UnexpectedValueException($this->l10n->t('A map step needs a mapping.'));
		}

	}//end validateConfig()

	/**
	 * Reshape every item through the mapping.
	 *
	 * An unresolvable mapping THROWS rather than returning the items unchanged.
	 * Passing them through would record the step as completed while nothing was
	 * transformed, and a downstream step reading the un-mapped shape would fail
	 * somewhere else entirely — the error would surface far from its cause.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The transformed items.
	 *
	 * @throws RuntimeException When the mapping cannot be resolved or applied.
	 *
	 * `$context` is part of the IFlowNode contract and unused here — a mapping
	 * transforms the item, not the run.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		$config = $call->config;
		return $this->mapAll(items: $items, reference: trim((string)($config['mapping'] ?? '')));
	}//end execute()

	/**
	 * Every item run through the mapping the reference names.
	 *
	 * `FlowItems::item()` is the item constructor every node uses; going through
	 * an injected factory would give the engine two ways to build an item and no
	 * way to tell which one a node used.
	 *
	 * @param array  $items     The input items.
	 * @param string $reference The mapping identifier.
	 *
	 * @return array The transformed items.
	 *
	 * @throws RuntimeException When the mapping cannot be resolved or applied.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	private function mapAll(array $items, string $reference): array {
		$mapping = $this->resolver->resolve(reference: $reference);

		$mapped = [];
		foreach ($items as $index => $item) {
			try {
				$result = $this->mappings->runMapping(mapping: $mapping, input: (array)($item[FlowItems::JSON] ?? []));
			} catch (Throwable $e) {
				throw new RuntimeException(sprintf('Mapping "%s" failed on item %d: %s', $reference, $index, $e->getMessage()), 0, $e);
			}

			$mapped[] = FlowItems::item(json: $result, options: new FlowItemOptions(binary: (array)($item[FlowItems::BINARY] ?? []), fromItemIndex: $index));
		}

		return $mapped;
	}//end mapAll()

	/**
	 * What kind of step this is. Reshapes each item.
	 *
	 * @return string The BPMN kind.
	 *
	 * @spec openspec/specs/flow-node-taxonomy/spec.md#requirement-a-node-declares-a-semantic-kind-drawn-from-bpmn
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_SCRIPT_TASK;

	}//end getKind()
}//end class

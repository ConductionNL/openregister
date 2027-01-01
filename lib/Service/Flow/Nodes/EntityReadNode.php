<?php

/**
 * The "Entity read" flow node: the state of another app's entity, by reference.
 *
 * A flow that needs to know something another app owns (whether a source's
 * webhook is registered, when a connection last succeeded) reads it here
 * through the reader that app registered for the entity type
 * ({@see \OCA\OpenRegister\Service\Flow\RegisterFlowEntityReadersEvent}),
 * instead of having the state mirrored into settings where it goes stale.
 * The reference may be a template over the item, so each item can name its
 * own entity.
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
 * @spec openspec/specs/flow-sync-nodes-2/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FieldAssignment;
use OCA\OpenRegister\Service\Flow\FlowEntityReaders;
use OCA\OpenRegister\Service\Flow\FlowEntityReadRequest;
use OCA\OpenRegister\Service\Flow\FlowFieldPath;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Flow\IFlowSideEffectFree;
use OCP\IL10N;
use OCP\IURLGenerator;
use RuntimeException;
use UnexpectedValueException;

/**
 * Puts an entity's state on every item, under the output field.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems, FlowFieldPath and FlowEntityReadRequest::forItem() are stateless helpers over their arguments.
 *
 * @spec openspec/specs/flow-sync-nodes-2/spec.md
 */
class EntityReadNode extends LogicNodeBase implements IFlowNode, EntityReadNodeInterface, IFlowNodeConfigKeys,
	IFlowNodeConfigForm, IFlowNodeTaxonomy, IFlowSideEffectFree
{

	/**
	 * What the step does when the reader knows no such entity.
	 *
	 * @var array<int, string>
	 */
	public const ON_MISSING = ['null', 'fail', 'skip'];

	/**
	 * Constructor.
	 *
	 * @param IL10N             $l10n    Translations.
	 * @param IURLGenerator     $urls    Icon URLs.
	 * @param FlowEntityReaders $readers The entity readers other apps registered.
	 */
	public function __construct(
		IL10N $l10n,
		IURLGenerator $urls,
		private readonly FlowEntityReaders $readers,
	) {
		parent::__construct(l10n: $l10n, urls: $urls);
	}//end __construct()

	/**
	 * The step type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.entity-read';
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Read entity state');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Read the current state of something another app configures, like an integration source, by its reference.');
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('openregister', 'app-dark.svg');
	}//end getIcon()

	/**
	 * The config vocabulary of an entity-read step.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return ['entity', 'reference', 'output', 'onMissing'];
	}//end configKeys()

	/**
	 * Which entity type, which entity, where its state goes.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function configForm(): array {
		return [$this->entityField(), $this->referenceField(), $this->outputField(), $this->onMissingField()];
	}//end configForm()

	/**
	 * The entity-type picker, offered by the apps that read entities.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function entityField(): array {
		return [
			'key' => 'entity',
			'label' => $this->l10n->t('Entity type'),
			'type' => 'select',
			'required' => true,
			'options' => array_map(static fn (string $type): array => ['value' => $type, 'label' => $type], $this->readers->types()),
			'help' => $this->l10n->t('The kind of entity, offered by the app that owns it, like "integriq.source".'),
		];
	}//end entityField()

	/**
	 * The reference field: the entity's slug or id.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function referenceField(): array {
		return [
			'key' => 'reference',
			'label' => $this->l10n->t('Reference'),
			'type' => 'text',
			'required' => true,
			'help' => $this->l10n->t('The entity\'s slug or id; may use the item, like "{{source}}".'),
		];
	}//end referenceField()

	/**
	 * The output field: where the state goes on each item.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function outputField(): array {
		return [
			'key' => 'output',
			'label' => $this->l10n->t('Output field'),
			'type' => 'text',
			'help' => $this->l10n->t('Where the state goes on each item. Defaults to "entity".'),
		];
	}//end outputField()

	/**
	 * The policy for an entity that does not exist.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function onMissingField(): array {
		return [
			'key' => 'onMissing',
			'label' => $this->l10n->t('When it does not exist'),
			'type' => 'select',
			'options' => [
				['value' => 'null', 'label' => $this->l10n->t('Set the output field to null (default)')],
				['value' => 'fail', 'label' => $this->l10n->t('Fail the step')],
				['value' => 'skip', 'label' => $this->l10n->t('Drop the item')],
			],
		];
	}//end onMissingField()

	/**
	 * Reject a step that names no entity type or reference, or an unknown policy.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run.
	 *
	 * @spec openspec/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		if (preg_match(FlowEntityReaders::TYPE_PATTERN, trim((string)($config['entity'] ?? ''))) !== 1) {
			throw new UnexpectedValueException($this->l10n->t('An entity-read step needs "entity": the entity type, like "integriq.source".'));
		}

		if (is_string($config['reference'] ?? null) === false || trim($config['reference']) === '') {
			throw new UnexpectedValueException($this->l10n->t('An entity-read step needs "reference": the entity\'s slug or id.'));
		}

		if (in_array((string)($config['onMissing'] ?? 'null'), self::ON_MISSING, true) === false) {
			throw new UnexpectedValueException($this->l10n->t('"onMissing" is one of: %s.', [implode(', ', self::ON_MISSING)]));
		}
	}//end validateConfig()

	/**
	 * Every item with the state of the entity its reference names.
	 *
	 * The same reference is read once per run of the step, however many items name it.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The items, each with the state on the output field.
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run or no app reads the type.
	 * @throws RuntimeException         When a reference renders empty, the reader fails, or the entity is missing under `fail`.
	 *
	 * @spec openspec/specs/flow-sync-nodes-2/spec.md
	 */
	public function execute(FlowNodeCall $call): array {
		$output       = $this->validatedOutputPath(config: $call->config);
		[$read, $out] = [[], []];
		foreach (array_values($call->items) as $index => $item) {
			$json    = (array)($item[FlowItems::JSON] ?? []);
			$request = $this->requestFor(call: $call, item: ['index' => $index, 'json' => $json]);
			$state   = $this->stateOnce(request: $request, read: $read);
			if ($state === null && $this->missing(config: $call->config, reference: $request->reference) === false) {
				continue;
			}

			FlowFieldPath::assign(json: $json, write: new FieldAssignment(path: $output, value: $state));
			$out[] = FlowItems::item(json: $json, options: new FlowItemOptions(binary: (array)($item[FlowItems::BINARY] ?? []), fromItemIndex: $index));
		}

		return $out;
	}//end execute()

	/**
	 * The field path the read state is written to, after the config is validated.
	 *
	 * @param array<string, mixed> $config The node config.
	 *
	 * @return string The `output` path, `entity` when none is set.
	 *
	 * @throws UnexpectedValueException When the config is invalid.
	 */
	private function validatedOutputPath(array $config): string {
		$this->validateConfig(config: $config);

		$output = trim((string)($config['output'] ?? ''));
		if ($output === '') {
			return 'entity';
		}

		return $output;
	}//end validatedOutputPath()

	/**
	 * The state of the reference a request names, read once per run however many items name it.
	 *
	 * @param FlowEntityReadRequest                                  $request The read request of one item.
	 * @param array<string, array{state: array<string, mixed>|null}> $read    The states read so far, by reference.
	 *
	 * @return array<string, mixed>|null The state, or null when the entity does not exist.
	 *
	 * @throws RuntimeException When the reader fails.
	 */
	private function stateOnce(FlowEntityReadRequest $request, array &$read): ?array {
		$read[$request->reference] ??= ['state' => $this->readers->read(request: $request)];
		return $read[$request->reference]['state'];
	}//end stateOnce()

	/**
	 * The read request one item names, refused when its reference renders empty.
	 *
	 * @param FlowNodeCall                                      $call The step configuration and the run context.
	 * @param array{index: int, json: array<array-key, mixed>} $item The item's position and its JSON.
	 *
	 * @return FlowEntityReadRequest The request.
	 *
	 * @throws RuntimeException When the reference renders empty.
	 */
	private function requestFor(FlowNodeCall $call, array $item): FlowEntityReadRequest {
		$request = FlowEntityReadRequest::forItem(
			entityType: trim((string)$call->config['entity']),
			template: (string)$call->config['reference'],
			json: $item['json'],
			context: $call->context
		);
		if ($request === null) {
			throw new RuntimeException(
				$this->l10n->t('Item %1$d names no entity: the reference "%2$s" rendered empty.', [$item['index'], (string)$call->config['reference']])
			);
		}

		return $request;
	}//end requestFor()

	/**
	 * What a missing entity does: keep the item with null, drop it, or fail.
	 *
	 * @param array  $config    The validated configuration.
	 * @param string $reference The reference that named nothing.
	 *
	 * @return bool True to keep the item, false to drop it.
	 *
	 * @throws RuntimeException When `onMissing` is `fail`.
	 */
	private function missing(array $config, string $reference): bool {
		$policy = (string)($config['onMissing'] ?? 'null');
		if ($policy === 'fail') {
			throw new RuntimeException(
				$this->l10n->t('There is no %1$s "%2$s" this run can read.', [trim((string)$config['entity']), $reference])
			);
		}

		return $policy === 'null';
	}//end missing()

	/**
	 * What kind of step this is. It asks another app's service, and changes nothing.
	 *
	 * @return string The BPMN kind.
	 *
	 * @spec openspec/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_SERVICE_TASK;
	}//end getKind()

	/**
	 * Where the palette lists the step: with the integrations.
	 *
	 * @return string The category.
	 *
	 * @spec openspec/specs/flow-sync-nodes-2/spec.md
	 */
	#[\Override]
	public function getCategory(): string {
		return IFlowNodeTaxonomy::CATEGORY_INTEGRATIONS;
	}//end getCategory()
}//end class

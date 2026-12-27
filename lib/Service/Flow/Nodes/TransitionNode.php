<?php

/**
 * Move an object through its lifecycle from inside a flow.
 *
 * `{action, data?, object?}`: runs `TransitionEngine::transition()` on the
 * item's object (or on the object `object` names) as the run's identity, so
 * the transition's guards, inputs, condition, authorization and audit behave
 * exactly as for a direct move. A refused move fails the step with the
 * engine's message; it never passes the item on as if the move happened.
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
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngineInterface;
use OCP\IL10N;
use OCP\IURLGenerator;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Applies a named lifecycle transition to each item's object.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowValueTemplate::render() and FlowItems::item() are the
 *   stateless renderer and item builder every node uses.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
 */
class TransitionNode extends ObjectNodeBase implements IFlowNode, TransitionNodeInterface, IFlowNodeConfigKeys, IFlowNodeTaxonomy,
	IFlowNodeConfigForm
{

	/**
	 * The step type.
	 *
	 * @var string
	 */
	public const TYPE = 'openregister.transition';

	/**
	 * Translations.
	 *
	 * @var IL10N
	 */
	private readonly IL10N $l10n;

	/**
	 * For the palette icon.
	 *
	 * @var IURLGenerator
	 */
	private readonly IURLGenerator $urls;

	/**
	 * Constructor.
	 *
	 * @param TransitionEngineInterface     $engine       The lifecycle engine.
	 * @param FlowNodePresentation $presentation Translations and the URL generator for the palette icon.
	 */
	public function __construct(
		private readonly TransitionEngineInterface $engine,
		FlowNodePresentation $presentation,
	) {
		$this->l10n = $presentation->l10n;
		$this->urls = $presentation->urls;
	}//end __construct()

	/**
	 * The step type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
	 */
	#[\Override]
	public function getId(): string {
		return self::TYPE;
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Lifecycle transition');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Move the object to its next status through a declared lifecycle transition.');
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/confirm.svg');
	}//end getIcon()

	/**
	 * The config vocabulary.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
	 */
	#[\Override]
	public function configKeys(): array {
		return ['action', 'data', 'object'];
	}//end configKeys()

	/**
	 * The fields of a transition step.
	 *
	 * `data` holds the transition's inputs, keyed by their own names, a shape
	 * the field vocabulary cannot describe: it stays in the JSON pane.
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
				'key' => 'action',
				'label' => $this->l10n->t('Transition'),
				'type' => 'text',
				'help' => $this->l10n->t(
					'The lifecycle action to run, such as "submit". Placeholders such as {{action}} are filled in from each item. '
						. 'The action\'s inputs are edited in the JSON pane as "data".'
				),
				'required' => true,
			],
			[
				'key' => 'object',
				'label' => $this->l10n->t('Object'),
				'type' => 'text',
				'help' => $this->l10n->t(
					'Which object to move. Leave empty to move the item\'s own object; placeholders such as {{uuid}} are '
						. 'filled in from each item.'
				),
			],
		];
	}//end configForm()

	/**
	 * Refuse a step that names no transition.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When `action` is missing or `data` is not an object.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		if (is_string($config['action'] ?? null) === false || trim((string)$config['action']) === '') {
			throw new UnexpectedValueException($this->l10n->t('Name the lifecycle transition to take in "action".'));
		}

		if (array_key_exists('data', $config) === true && is_array($config['data']) === false) {
			throw new UnexpectedValueException($this->l10n->t('"data" must be an object of transition inputs.'));
		}
	}//end validateConfig()

	/**
	 * Take the transition on each item's object.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array One item per moved object, carrying the saved object.
	 *
	 * @throws RuntimeException When an item names no object or the engine refuses the move.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		$config = $call->config;
		$this->validateConfig(config: $config);

		return $this->transitionAll(items: $items, config: $config);
	}//end execute()

	/**
	 * Fire the configured transition on the object each item names.
	 *
	 * @param array $items  The input items.
	 * @param array $config The validated step configuration.
	 *
	 * @return array One item per input, carrying the transitioned object.
	 *
	 * @throws RuntimeException When a transition is refused or fails.
	 */
	private function transitionAll(array $items, array $config): array {
		$out = [];
		foreach ($items as $index => $item) {
			$json = (array)($item[FlowItems::JSON] ?? []);
			$out[] = FlowItems::item(json: $this->transitioned(json: $json, config: $config), options: new FlowItemOptions(fromItemIndex: $index));
		}

		return $out;
	}//end transitionAll()

	/**
	 * Fire the configured transition for one item's record.
	 *
	 * @param array $json   The item's record.
	 * @param array $config The validated step configuration.
	 *
	 * @return array The transitioned object, serialised.
	 *
	 * @throws RuntimeException When the transition is refused or fails.
	 */
	private function transitioned(array $json, array $config): array {
		$objectId = $this->objectIdOf(json: $json, config: $config);
		$action = (string)FlowValueTemplate::render(value: $config['action'], json: $json);
		$data = (array)FlowValueTemplate::render(value: ($config['data'] ?? []), json: $json);

		try {
			$saved = $this->engine->transition(objectId: $objectId, action: $action, data: $data);
		} catch (Throwable $e) {
			throw new RuntimeException($e->getMessage(), 0, $e);
		}

		return $saved->jsonSerialize();
	}//end transitioned()

	/**
	 * The object an item asks to move: the configured one, or the item's own.
	 *
	 * @param array<string, mixed> $json   The item's record.
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return string The object's id.
	 *
	 * @throws RuntimeException When no object can be named.
	 */
	private function objectIdOf(array $json, array $config): string {
		$self = (array)($json['@self'] ?? []);
		$objectId = trim((string)($json['uuid'] ?? ($self['id'] ?? ($json['id'] ?? ''))));

		$configured = ($config['object'] ?? null);
		if (is_string($configured) === true && trim($configured) !== '') {
			$objectId = trim((string)FlowValueTemplate::render(value: $configured, json: $json));
		}

		if ($objectId === '') {
			throw new RuntimeException($this->l10n->t('The transition step could not tell which object to move.'));
		}

		return $objectId;
	}//end objectIdOf()
}//end class

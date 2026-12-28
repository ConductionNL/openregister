<?php

/**
 * Reads an object's audit trail onto the item.
 *
 * The endpoint pipeline's `audit_trail` rule had no flow equivalent, so an
 * integration that needed to hand an object's history to its caller had to be
 * built as an endpoint rule chain. This node is that capability as a step.
 *
 * Two departures from the rule, both deliberate:
 *
 *  - The read runs AS the run's acting identity (`runAs`), and the object is
 *    first read through the RBAC-enforcing object read. The audit trail is the
 *    object's history; someone who may not read the object may not read that
 *    either.
 *  - An object or entry that does not resolve FAILS the step. The rule answered
 *    a missing entry with a 404 response; a flow has no response at that point,
 *    and completing with an empty history would be indistinguishable from an
 *    object that simply has none.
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
 * @spec openspec/specs/flow-rule-parity/spec.md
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
use RuntimeException;
use UnexpectedValueException;

/**
 * Puts an object's audit trail, or one entry of it, on each item.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */
class AuditTrailNode extends ObjectNodeBase implements
	IFlowNode,
	AuditTrailNodeInterface,
	IFlowNodeConfigKeys,
	IFlowNodeConfigForm,
	IFlowNodeTaxonomy
{

	/**
	 * The step type.
	 *
	 * @var string
	 */
	public const NODE_ID = 'openregister.audit-trail';

	/**
	 * Where the trail lands when the step names no `output`.
	 *
	 * @var string
	 */
	private const DEFAULT_OUTPUT_KEY = 'auditTrail';

	/**
	 * Constructor.
	 *
	 * @param AuditTrailReader     $reader       Reads the trail as the run's acting identity.
	 * @param FlowNodePresentation $presentation Translations and the palette icon.
	 */
	public function __construct(
		private readonly AuditTrailReader $reader,
		private readonly FlowNodePresentation $presentation,
	) {
	}//end __construct()

	/**
	 * The step type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return self::NODE_ID;
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->presentation->l10n->t('Read audit trail');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->presentation->l10n->t('Put the audit trail of an object, or one entry of it, on the item.');
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->presentation->urls->imagePath('core', 'actions/history.svg');
	}//end getIcon()

	/**
	 * The config vocabulary of an audit-trail step.
	 *
	 * `object` names the object (a template over the item, e.g. `{{uuid}}`),
	 * `entry` optionally narrows to one audit-trail entry by its uuid, and
	 * `output` is the item key the result lands under.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return ['object', 'entry', 'output'];
	}//end configKeys()

	/**
	 * The editor form.
	 *
	 * @return array<int, array<string, mixed>> The fields.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	#[\Override]
	public function configForm(): array {
		return [
			$this->objectField(),
			$this->entryField(),
			$this->outputField(),
		];
	}//end configForm()

	/**
	 * The form field naming the object whose trail to read.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function objectField(): array {
		$l10n = $this->presentation->l10n;

		return [
			'key' => 'object',
			'label' => $l10n->t('Object'),
			'type' => 'text',
			'required' => true,
			'help' => $l10n->t('The uuid of the object whose audit trail to read. Placeholders such as {{ uuid }} are filled from the item.'),
		];
	}//end objectField()

	/**
	 * The form field narrowing the read to one entry.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function entryField(): array {
		$l10n = $this->presentation->l10n;

		return [
			'key' => 'entry',
			'label' => $l10n->t('Entry'),
			'type' => 'text',
			'help' => $l10n->t('One audit-trail entry to read. Leave empty to read the whole trail.'),
		];
	}//end entryField()

	/**
	 * The form field naming where the trail lands on the item.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function outputField(): array {
		$l10n = $this->presentation->l10n;

		return [
			'key' => 'output',
			'label' => $l10n->t('Output field'),
			'type' => 'text',
			'help' => $l10n->t('Where the trail lands on the item. Defaults to auditTrail.'),
		];
	}//end outputField()

	/**
	 * Refuse a step that names no object.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When no object is named.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		if (is_string($config['object'] ?? null) === false || trim($config['object']) === '') {
			throw new UnexpectedValueException($this->presentation->l10n->t('An audit-trail step needs an object.'));
		}

		if (array_key_exists('entry', $config) === true && is_string($config['entry']) === false) {
			throw new UnexpectedValueException($this->presentation->l10n->t('An audit-trail step\'s entry must be text.'));
		}
	}//end validateConfig()

	/**
	 * Read the trail once per item.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The items, each with the trail (or the one entry) added.
	 *
	 * @throws RuntimeException When the run has no usable acting identity, or the object or entry does not resolve.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	public function execute(FlowNodeCall $call): array {
		if ($call->items === []) {
			return [];
		}

		$this->validateConfig(config: $call->config);

		return $this->readTrails(call: $call);
	}//end execute()

	/**
	 * Read the trail for every item of a validated, non-empty call.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The items, each with the trail (or the one entry) added.
	 *
	 * @throws RuntimeException When the run has no usable acting identity, or the object or entry does not resolve.
	 */
	private function readTrails(FlowNodeCall $call): array {
		$owner  = $this->reader->owner(context: $call->context);
		$output = $this->outputKey(config: $call->config);

		$out = [];
		foreach ($call->items as $index => $item) {
			$json          = (array)($item[FlowItems::JSON] ?? []);
			$json[$output] = $this->reader->trailFor(owner: $owner, target: $this->target(config: $call->config, json: $json));
			$out[]         = FlowItems::item(
				json: $json,
				options: new FlowItemOptions(binary: (array)($item[FlowItems::BINARY] ?? []), fromItemIndex: (int)$index)
			);
		}

		return $out;
	}//end readTrails()

	/**
	 * The object, and the entry if one is configured, rendered against one item.
	 *
	 * @param array $config The step configuration.
	 * @param array $json   The item's record.
	 *
	 * @return AuditTrailTarget The target of the read.
	 *
	 * @throws RuntimeException When a configured template renders empty or leaves a placeholder unresolved.
	 */
	private function target(array $config, array $json): AuditTrailTarget {
		$object = $this->render(template: (string)$config['object'], json: $json, key: 'object');
		if (trim((string)($config['entry'] ?? '')) === '') {
			return new AuditTrailTarget(object: $object);
		}

		return new AuditTrailTarget(
			object: $object,
			entry: $this->render(template: (string)$config['entry'], json: $json, key: 'entry')
		);
	}//end target()

	/**
	 * What kind of step this is: it reads from the register.
	 *
	 * @return string The BPMN kind.
	 *
	 * @spec openspec/specs/flow-node-taxonomy/spec.md#requirement-a-node-declares-a-semantic-kind-drawn-from-bpmn
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_SERVICE_TASK;
	}//end getKind()

	/**
	 * Render a config template against the item, refusing an empty result.
	 *
	 * An identifier that renders empty would read a different object than the
	 * author meant — or none — and report success either way.
	 *
	 * @param string $template The template.
	 * @param array  $json     The item's record.
	 * @param string $key      The config key, for the message.
	 *
	 * @return string The rendered identifier.
	 *
	 * @throws RuntimeException When the template renders empty or leaves a placeholder unresolved.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 */
	private function render(string $template, array $json, string $key): string {
		$rendered = FlowValueTemplate::renderTracked(value: $template, json: $json);
		$value    = trim((string)$rendered['value']);
		if ($rendered['unresolved'] !== [] || $value === '') {
			throw new RuntimeException(
				$this->presentation->l10n->t(
					'The audit-trail step\'s %s could not be rendered from this item.',
					[$key]
				)
			);
		}

		return $value;
	}//end render()

	/**
	 * The item key the result lands under.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return string The key.
	 */
	private function outputKey(array $config): string {
		$key = trim((string)($config['output'] ?? ''));
		if ($key === '') {
			return self::DEFAULT_OUTPUT_KEY;
		}

		return $key;
	}//end outputKey()
}//end class

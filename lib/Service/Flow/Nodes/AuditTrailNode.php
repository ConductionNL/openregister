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

use JsonSerializable;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCP\IUser;
use OCP\IUserManager;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Puts an object's audit trail, or one entry of it, on each item.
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
	 * @param ObjectOperationsInterface $objects      Object reads (RBAC-enforcing) and the audit-trail read.
	 * @param IUserManager              $userManager  Resolves the acting identity.
	 * @param FlowNodePresentation      $presentation Translations and the palette icon.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly IUserManager $userManager,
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
		$owner  = $this->resolveOwner(context: $call->context);
		$output = $this->outputKey(config: $call->config);

		$out = [];
		foreach ($call->items as $index => $item) {
			$json          = (array)($item[FlowItems::JSON] ?? []);
			$json[$output] = $this->trailFor(owner: $owner, target: $this->target(config: $call->config, json: $json));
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
	 * The trail of one object, or one entry of it, read as the acting identity.
	 *
	 * @param IUser            $owner  The acting identity.
	 * @param AuditTrailTarget $target The object and, optionally, the one entry.
	 *
	 * @return array The trail as a list of entries, or the one entry.
	 *
	 * @throws RuntimeException When the object cannot be read or the entry does not exist.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	private function trailFor(IUser $owner, AuditTrailTarget $target): array {
		$entries = $this->readEntries(owner: $owner, target: $target);
		if ($target->entry === null) {
			return $entries;
		}

		if (count($entries) !== 1) {
			throw new RuntimeException(
				$this->presentation->l10n->t('Object "%s" has no audit-trail entry "%s".', [$target->object, $target->entry])
			);
		}

		return $entries[0];
	}//end trailFor()

	/**
	 * The object's trail entries, as plain records, read as the acting identity.
	 *
	 * The object is read through the RBAC-enforcing find first: the trail read
	 * itself does not check access, so without this a flow could read the
	 * history of an object its acting identity may not see.
	 *
	 * @param IUser            $owner  The acting identity.
	 * @param AuditTrailTarget $target The object and the entry filter.
	 *
	 * @return array<int, array> The entries.
	 *
	 * @throws RuntimeException When the object cannot be read.
	 */
	private function readEntries(IUser $owner, AuditTrailTarget $target): array {
		try {
			$logs = $this->objects->runAs(
				$owner,
				function () use ($target): array {
					// A lookup, not a person opening the record: read without an audit row.
					$found = $this->objects->findSilent(id: $target->object);

					return $this->objects->getLogs(uuid: (string)$found->getUuid(), filters: $target->filters());
				}
			);
		} catch (Throwable $e) {
			throw $this->unreadable(object: $target->object, cause: $e);
		}

		return array_values(array_map(static fn ($log): array => self::plain(log: $log), (array)$logs));
	}//end readEntries()

	/**
	 * The failure for an object whose trail could not be read.
	 *
	 * @param string    $object The object uuid or id.
	 * @param Throwable $cause  Why the read failed.
	 *
	 * @return RuntimeException The failure.
	 */
	private function unreadable(string $object, Throwable $cause): RuntimeException {
		return new RuntimeException(
			$this->presentation->l10n->t('The audit-trail step could not read object "%s": %s', [$object, $cause->getMessage()]),
			0,
			$cause
		);
	}//end unreadable()

	/**
	 * One audit-trail entry as a plain record.
	 *
	 * @param mixed $log The entry as the read returned it.
	 *
	 * @return array The record.
	 */
	private static function plain(mixed $log): array {
		if ($log instanceof JsonSerializable) {
			return (array)$log->jsonSerialize();
		}

		return (array)$log;
	}//end plain()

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

	/**
	 * The run's acting identity, whose rights bound the read.
	 *
	 * @param array $context Run-level metadata.
	 *
	 * @return IUser The acting identity.
	 *
	 * @throws RuntimeException When the run names no usable, enabled account.
	 */
	private function resolveOwner(array $context): IUser {
		$uid  = $this->runAsUid(context: $context);
		$user = $this->userManager->get($uid);
		if ($user === null || $user->isEnabled() === false) {
			throw new RuntimeException(
				$this->presentation->l10n->t(
					'This flow run\'s acting identity "%s" (runAs) is not an enabled user account; the audit-trail read is refused.',
					[$uid]
				)
			);
		}

		return $user;
	}//end resolveOwner()

	/**
	 * The uid the run acts as, trimmed.
	 *
	 * @param array $context Run-level metadata.
	 *
	 * @return string The uid.
	 *
	 * @throws RuntimeException When the run names no acting identity.
	 */
	private function runAsUid(array $context): string {
		$uid = ($context[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY] ?? null);
		if (is_string($uid) === false || trim($uid) === '') {
			throw new RuntimeException(
				$this->presentation->l10n->t('This flow run has no acting identity (runAs); an audit-trail read must be attributable.')
			);
		}

		return trim($uid);
	}//end runAsUid()
}//end class

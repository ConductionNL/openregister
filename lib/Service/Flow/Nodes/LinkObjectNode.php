<?php

/**
 * Create or link an object related to the item's object.
 *
 * Two modes, one per config shape:
 *
 * - `{register, schema, data, relation?}` creates an object from `data`
 *   (rendered against the item) and, when `relation` is named, writes the new
 *   object's uuid into that property of the item's object (appended when the
 *   property holds a list);
 * - `{handoff: "<key>"}` runs the item's schema's declared
 *   `x-openregister-handoff` entry through the handoff engine, which resolves
 *   the app implementing the target kind, maps the fields and links both sides.
 *
 * 🔴 AN ABSENT IMPLEMENTER FAILS THE STEP with `not-available`. It never
 * succeeds silently: `whenUnavailable: hide` only governs whether a handoff is
 * LISTED, and a run that reached this step was asked to do the work.
 *
 * Both writes go through the normal object write path as the run's identity,
 * so the person's rights apply.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\HandoffException;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectHandoffInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\LookupReadInterface;
use OCP\IL10N;
use OCP\IURLGenerator;
use RuntimeException;
use UnexpectedValueException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * Creates a related object, or runs a declared handoff, per item.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowValueTemplate::render() and FlowItems::item() are the
 *   stateless renderer and item builder every node uses.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
 */
class LinkObjectNode extends ObjectNodeBase implements IFlowNode, LinkObjectNodeInterface, IFlowNodeConfigKeys, IFlowNodeTaxonomy,
	IFlowNodeConfigForm
{
	use FormFieldsTrait;

	/**
	 * The step type.
	 *
	 * @var string
	 */
	public const TYPE = 'openregister.link-object';

	/**
	 * The failure code of a handoff whose implementer is absent.
	 *
	 * @var string
	 */
	public const NOT_AVAILABLE = 'not-available';

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects  The object write path.
	 * @param ObjectHandoffInterface    $handoffs The handoff engine.
	 * @param IL10N                     $l10n     Translations.
	 * @param IURLGenerator             $urls     For the palette icon.
	 * @param LookupReadInterface       $lookups  Labels the source read as a lookup.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly ObjectHandoffInterface $handoffs,
		private readonly IL10N $l10n,
		private readonly IURLGenerator $urls,
		private readonly LookupReadInterface $lookups,
	) {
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
		return $this->l10n->t('Create or link an object');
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
		return $this->l10n->t('Create a related object and link it, or hand the object over to another app.');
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
		return $this->urls->imagePath('core', 'actions/public.svg');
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
		return ['register', 'schema', 'data', 'relation', 'handoff'];
	}//end configKeys()

	/**
	 * The fields of a link-object step.
	 *
	 * `data` is keyed by the target schema's own property names, a shape the
	 * field vocabulary cannot describe: it stays in the JSON pane.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-node-config-forms/tasks.md
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 * @spec openspec/changes/archive/2026-11-30-server-hands-out-versioned-paths/tasks.md
	 */
	#[\Override]
	public function configForm(): array {
		return [
			$this->registerField(),
			$this->schemaField(),
			$this->relationField(),
			$this->handoffField(),
		];
	}//end configForm()

	/**
	 * Create mode: the register the new object is created in.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function registerField(): array {
		$help = $this->l10n->t(
			'Create mode: the register the new object is created in. Name a register and schema, or a handoff, '
				. 'not both.'
		);

		return $this->field(field: new NodeFormField(key: 'register', label: $this->l10n->t('Register'), type: 'select', help: $help))
			+ ['optionsFrom' => '/apps/openregister/api/v1/registers'];
	}//end registerField()

	/**
	 * Create mode: the schema of the new object.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function schemaField(): array {
		$help = $this->l10n->t(
			'Create mode: the schema of the new object. Its properties are edited in the JSON pane as "data"; '
				. 'placeholders such as {{uuid}} are filled in from each item.'
		);

		return $this->field(field: new NodeFormField(key: 'schema', label: $this->l10n->t('Schema'), type: 'select', help: $help))
			+ ['optionsFrom' => '/apps/openregister/api/v1/schemas'];
	}//end schemaField()

	/**
	 * Create mode: the property that receives the new object's uuid.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function relationField(): array {
		$help = $this->l10n->t(
			'Create mode: the property of the item\'s object that receives the new object\'s uuid. Leave empty to '
				. 'create without linking.'
		);

		return $this->field(field: new NodeFormField(key: 'relation', label: $this->l10n->t('Link through property'), type: 'text', help: $help));
	}//end relationField()

	/**
	 * Handoff mode: the declared handoff to run.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function handoffField(): array {
		$help = $this->l10n->t(
			'Handoff mode: the key of a handoff the item\'s schema declares. A handoff whose app is not installed '
				. 'fails the step.'
		);

		return $this->field(field: new NodeFormField(key: 'handoff', label: $this->l10n->t('Handoff'), type: 'text', help: $help));
	}//end handoffField()

	/**
	 * Refuse a step that names neither a target nor a handoff, or both.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the configuration is unusable.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$this->assertHandoffOrTarget(config: $config);

		if (array_key_exists('data', $config) === true && is_array($config['data']) === false) {
			throw new UnexpectedValueException($this->l10n->t('"data" must be an object.'));
		}
	}//end validateConfig()

	/**
	 * A link step names exactly one of a handoff, or a register and schema to create the object in.
	 *
	 * @param array<string, mixed> $config The step config.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When it names both or neither.
	 */
	private function assertHandoffOrTarget(array $config): void {
		$handoff = trim((string)($config['handoff'] ?? ''));
		$target  = self::namesTarget(config: $config);

		if ($handoff !== '' && $target === true) {
			throw new UnexpectedValueException($this->l10n->t('Name either a "handoff" or a "register" and "schema", not both.'));
		}

		if ($handoff === '' && $target === false) {
			throw new UnexpectedValueException($this->l10n->t('Name a "handoff", or the "register" and "schema" to create the object in.'));
		}
	}//end assertHandoffOrTarget()

	/**
	 * Whether the config names both a register and a schema.
	 *
	 * @param array<string, mixed> $config The step config.
	 *
	 * @return bool True when both are non-blank.
	 */
	private static function namesTarget(array $config): bool {
		return trim((string)($config['register'] ?? '')) !== '' && trim((string)($config['schema'] ?? '')) !== '';
	}//end namesTarget()

	/**
	 * Create and link, or hand over, once per item.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The items, each carrying what was linked under `linked`.
	 *
	 * @throws RuntimeException `not-available` when a handoff's implementer is absent, or the write's refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		$config = $call->config;
		$this->validateConfig(config: $config);

		return $this->linkEach(items: $items, config: $config);
	}//end execute()

	/**
	 * Create and link, or hand over, for every item in order.
	 *
	 * @param array $items  The input items.
	 * @param array $config The validated step configuration.
	 *
	 * @return array The items, each carrying what was linked under `linked`.
	 */
	private function linkEach(array $items, array $config): array {
		$out = [];
		foreach ($items as $index => $item) {
			$json = (array)($item[FlowItems::JSON] ?? []);

			$handoff = trim((string)($config['handoff'] ?? ''));
			$json['linked'] = match ($handoff) {
				'' => $this->createAndLink(json: $json, config: $config),
				default => $this->handOver(json: $json, handoff: $handoff),
			};

			$out[] = FlowItems::item(json: $json, options: new FlowItemOptions(binary: (array)($item[FlowItems::BINARY] ?? []), fromItemIndex: $index));
		}

		return $out;
	}//end linkEach()

	/**
	 * Run a declared handoff on the item's object.
	 *
	 * @param array<string, mixed> $json    The item's record.
	 * @param string               $handoff The declared handoff key.
	 *
	 * @return array<string, mixed> The handoff's answer.
	 *
	 * @throws RuntimeException `not-available` when the implementer is absent.
	 */
	private function handOver(array $json, string $handoff): array {
		$subject = $this->subjectOf(json: $json);

		try {
			return $this->handoffs->execute(
				register: $subject['register'],
				schema: $subject['schema'],
				id: $subject['uuid'],
				handoffId: $handoff
			);
		} catch (HandoffException $e) {
			throw self::stepFailure(refusal: $e);
		}
	}//end handOver()

	/**
	 * The step failure for a handoff refusal: `not-available` when the implementer is absent,
	 * otherwise the refusal's own message.
	 *
	 * @param HandoffException $refusal The handoff engine's refusal.
	 *
	 * @return RuntimeException
	 */
	private static function stepFailure(HandoffException $refusal): RuntimeException {
		$message = $refusal->getMessage();
		if ($refusal->getErrorCode() === HandoffException::PROVIDER_UNAVAILABLE) {
			$message = self::NOT_AVAILABLE . ': ' . $message;
		}

		return new RuntimeException($message, 0, $refusal);
	}//end stepFailure()

	/**
	 * Create the configured object and write its uuid into the relation.
	 *
	 * @param array<string, mixed> $json   The item's record.
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return array<string, mixed> The created object.
	 */
	private function createAndLink(array $json, array $config): array {
		$created = $this->objects->saveObject(
			object: (array)FlowValueTemplate::render(value: ($config['data'] ?? []), json: $json),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: (string)$config['register'], schema: (string)$config['schema'])
			)
		);

		$relation = trim((string)($config['relation'] ?? ''));
		if ($relation !== '') {
			$this->writeRelation(json: $json, link: new RelationLink(relation: $relation, uuid: (string)$created->getUuid()));
		}

		return $created->jsonSerialize();
	}//end createAndLink()

	/**
	 * Write a uuid into a relation property of the item's object.
	 *
	 * @param array<string, mixed> $json The item's record.
	 * @param RelationLink         $link The property and the related object's uuid.
	 *
	 * @return void
	 */
	private function writeRelation(array $json, RelationLink $link): void {
		$source = $this->linkSource(json: $json);

		$this->objects->saveObject(
			object: $this->withRelation(data: $source->getObject(), link: $link),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $source->getRegister(), schema: $source->getSchema()),
				uuid: (string)$source->getUuid()
			)
		);
	}//end writeRelation()

	/**
	 * The item's object, looked up to write back to.
	 *
	 * @param array<string, mixed> $json The item's record.
	 *
	 * @return ObjectEntity The object to link from.
	 *
	 * @throws RuntimeException When the object no longer exists.
	 */
	private function linkSource(array $json): ObjectEntity {
		$subject = $this->subjectOf(json: $json);
		// A lookup to write back to, not a person opening the object.
		$source = $this->lookups->asLookup(fn () => $this->objects->find(id: $subject['uuid']));
		if ($source === null) {
			throw new RuntimeException($this->l10n->t('The object to link to no longer exists.'));
		}

		return $source;
	}//end linkSource()

	/**
	 * The object's data with the uuid written into the relation: appended
	 * (once) to a list relation, otherwise set.
	 *
	 * @param array<string, mixed> $data The object's data.
	 * @param RelationLink         $link The property and the related object's uuid.
	 *
	 * @return array<string, mixed> The data to save.
	 */
	private function withRelation(array $data, RelationLink $link): array {
		$current = ($data[$link->relation] ?? null);
		$data[$link->relation] = $link->uuid;
		if (is_array($current) === true) {
			$data[$link->relation] = array_values(array_unique(array_merge($current, [$link->uuid])));
		}

		return $data;
	}//end withRelation()

	/**
	 * The uuid, register and schema of the object an item is about.
	 *
	 * @param array<string, mixed> $json The item's record.
	 *
	 * @return array{uuid: string, register: string, schema: string} The subject.
	 *
	 * @throws RuntimeException When the item names no object.
	 */
	private function subjectOf(array $json): array {
		$self = (array)($json['@self'] ?? []);
		$uuid = trim((string)($json['uuid'] ?? ($self['id'] ?? ($json['id'] ?? ''))));
		if ($uuid === '') {
			throw new RuntimeException($this->l10n->t('The link step could not tell which object the item is.'));
		}

		return [
			'uuid' => $uuid,
			'register' => (string)($self['register'] ?? ''),
			'schema' => (string)($self['schema'] ?? ''),
		];
	}//end subjectOf()
}//end class

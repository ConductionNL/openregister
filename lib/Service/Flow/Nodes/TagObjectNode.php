<?php

/**
 * Add or remove a Nextcloud system tag on the object of each item.
 *
 * AS THE RUN'S IDENTITY, NEVER AS THE SYSTEM
 * ------------------------------------------
 * The step acts as `runAs`, else the person who triggered the run. A run with
 * neither tags nothing and fails the step. Inside `runAs()` each target is
 * loaded with RBAC and multitenancy on and must be an object that identity
 * may UPDATE: a tag changes how a record is shown and filtered, so read is not
 * enough. A target it cannot load or may not update fails the step, naming
 * the object; the engine's `onError` policy decides what happens next.
 *
 * IDEMPOTENT, SO IT CANNOT LOOP ON ITSELF
 * ---------------------------------------
 * Adding a tag an object already has, or removing one it does not have,
 * assigns or unassigns nothing, so no tag event is raised and a flow triggered
 * on `tag.assigned` does not start again because of its own step.
 *
 * A colour given on the step is set on the tag when the tag is created, and
 * on an existing tag only when it has none. Items pass through unchanged.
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
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\TaggingHandlerInterface;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\WorkflowEngine\IManager;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Puts a tag on, or takes it off, the object of each item.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowValueTemplate::render() is the stateless renderer every node uses.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class TagObjectNode implements IFlowNode, IFlowNodeConfigKeys, IFlowNodeConfigForm, IFlowNodeTaxonomy, TagObjectNodeInterface {

	/**
	 * The step type this node answers to.
	 *
	 * @var string
	 */
	public const TYPE = 'openregister.tag-object';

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
	 * Reads and checks the step configuration.
	 *
	 * @var TagStepConfig
	 */
	private readonly TagStepConfig $config;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects     Loads each target as the run identity, RBAC-enforcing.
	 * @param TaggingHandlerInterface   $tags        Reads, assigns and removes object tags.
	 * @param ObjectUpdateRightsInterface $rights    Answers whether the run identity may update a target.
	 * @param IUserManager              $userManager Resolves the run's acting identity.
	 * @param FlowNodePresentation      $presentation Translations and the palette icon.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly TaggingHandlerInterface $tags,
		private readonly ObjectUpdateRightsInterface $rights,
		private readonly IUserManager $userManager,
		FlowNodePresentation $presentation,
	) {
		$this->l10n = $presentation->l10n;
		$this->urls = $presentation->urls;
		$this->config = new TagStepConfig(l10n: $this->l10n);
	}//end __construct()

	/**
	 * The step type.
	 *
	 * @return string The node id.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return self::TYPE;
	}//end getId()

	/**
	 * The palette label.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Tag an object');
	}//end getDisplayName()

	/**
	 * The palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Put a tag on the object, or take it off. A tag can carry a colour.');
	}//end getDescription()

	/**
	 * The palette icon, shipped by the app so it cannot go missing under it.
	 *
	 * @return string The icon path.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('openregister', 'tag.svg');
	}//end getIcon()

	/**
	 * Available in both flow scopes, as the object-write node is.
	 *
	 * @param int $scope The workflow engine scope.
	 *
	 * @return bool True when available.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function isAvailableForScope(int $scope): bool {
		return in_array($scope, [IManager::SCOPE_ADMIN, IManager::SCOPE_USER], true);
	}//end isAvailableForScope()

	/**
	 * Top-level configuration keys.
	 *
	 * @return array<int, string> The keys.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return ['operation', 'tag', 'color', 'uuid', 'createIfMissing'];
	}//end configKeys()

	/**
	 * The editor form.
	 *
	 * @return array<int, array<string, mixed>> The fields.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function configForm(): array {
		return [
			$this->operationField(),
			$this->tagField(),
			$this->colourField(),
			$this->objectField(),
			$this->createIfMissingField(),
		];
	}//end configForm()

	/**
	 * The form field choosing between adding and removing the tag.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function operationField(): array {
		return [
			'key' => 'operation',
			'label' => $this->l10n->t('Action'),
			'type' => 'select',
			'options' => [
				['value' => 'add', 'label' => $this->l10n->t('Add the tag')],
				['value' => 'remove', 'label' => $this->l10n->t('Remove the tag')],
			],
		];
	}//end operationField()

	/**
	 * The form field naming the tag.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function tagField(): array {
		return [
			'key' => 'tag',
			'label' => $this->l10n->t('Tag'),
			'type' => 'text',
			'help' => $this->l10n->t('The tag name, such as "Large deal". It can use fields of the item, such as {{status}}.'),
		];
	}//end tagField()

	/**
	 * The form field giving the colour of a new or colourless tag.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function colourField(): array {
		return [
			'key' => 'color',
			'label' => $this->l10n->t('Colour'),
			'type' => 'text',
			'help' => $this->l10n->t(
				'Optional, six hex digits such as d94c3d. Set when the tag is created, or on a tag that has no colour yet.'
			),
		];
	}//end colourField()

	/**
	 * The form field naming the object to tag.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function objectField(): array {
		return [
			'key' => 'uuid',
			'label' => $this->l10n->t('Object'),
			'type' => 'text',
			'help' => $this->l10n->t('Which object to tag. Leave empty to tag the object the step receives.'),
		];
	}//end objectField()

	/**
	 * The form field allowing the step to create a missing tag.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function createIfMissingField(): array {
		return [
			'key' => 'createIfMissing',
			'label' => $this->l10n->t('Create the tag when it does not exist'),
			'type' => 'boolean',
			'help' => $this->l10n->t('On by default. Off: adding a tag that does not exist fails the step.'),
		];
	}//end createIfMissingField()

	/**
	 * Refuse a configuration the run could not act on.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$this->config->validate(config: $config);
	}//end validateConfig()

	/**
	 * Add or remove the tag on each item's object, as the run identity.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The items, unchanged.
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run.
	 * @throws RuntimeException When the run has no identity, or a target cannot be tagged.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		// An empty firing tags nothing and needs no identity: after a route,
		// the un-taken branch's steps still fire with zero items.
		if ($items === []) {
			return $items;
		}

		$this->validateConfig(config: $call->config);
		$changes = $this->changesFor(items: $items, config: $call->config);
		$actor = $this->actingUser(context: $call->context);
		$this->objects->runAs($actor, function () use ($changes, $call, $actor): void {
			foreach ($changes as $change) {
				$this->apply(change: $change, config: $call->config, actor: $actor);
			}
		});

		return $items;
	}//end execute()

	/**
	 * The distinct (object, tag) pairs this firing touches, in item order.
	 *
	 * @param array $items  The items.
	 * @param array $config The step configuration.
	 *
	 * @return list<array{uuid: string, tag: string}> The pairs.
	 *
	 * @throws RuntimeException When an item names no object or renders an empty tag.
	 */
	private function changesFor(array $items, array $config): array {
		$changes = [];
		foreach ($items as $index => $item) {
			$change = $this->changeOf(json: self::jsonOf(item: $item), config: $config);
			if ($change === null) {
				throw new RuntimeException(
					$this->l10n->t('Item %s names no object to tag: it has no uuid and the step names none.', [(string)$index])
				);
			}

			$changes[$change['uuid']."\0".$change['tag']] = $change;
		}

		return array_values($changes);
	}//end changesFor()

	/**
	 * The JSON of an item, or an empty array when it carries none.
	 *
	 * @param mixed $item The item.
	 *
	 * @return array The JSON.
	 */
	private static function jsonOf(mixed $item): array {
		$json = ($item[FlowItems::JSON] ?? []);
		if (is_array($json) === false) {
			return [];
		}

		return $json;
	}//end jsonOf()

	/**
	 * The (object, tag) pair one item names, or null when it names no object.
	 *
	 * @param array $json   The item's JSON.
	 * @param array $config The step configuration.
	 *
	 * @return array{uuid: string, tag: string}|null The pair.
	 *
	 * @throws RuntimeException When the tag renders empty.
	 */
	private function changeOf(array $json, array $config): ?array {
		$uuid = $this->targetOf(json: $json, configured: ($config['uuid'] ?? null));
		if ($uuid === '') {
			return null;
		}

		$tag = trim((string)FlowValueTemplate::render((string)$config['tag'], $json));
		if ($tag === '') {
			throw new RuntimeException($this->l10n->t('The tag name is empty for object %s.', [$uuid]));
		}

		return ['uuid' => $uuid, 'tag' => $tag];
	}//end changeOf()

	/**
	 * The uuid of the object an item names: the rendered `uuid` template, else the item's own uuid.
	 *
	 * An item's own uuid is its `uuid`, or, for an item that is a rendered object (what an object
	 * trigger puts in the run), the `@self.id` of its envelope.
	 *
	 * @param array $json       The item's JSON.
	 * @param mixed $configured The configured `uuid` template.
	 *
	 * @return string The uuid, or an empty string.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-can-add-or-remove-a-tag-on-an-object
	 */
	private function targetOf(array $json, mixed $configured): string {
		if (is_string($configured) === true && trim($configured) !== '') {
			return trim((string)FlowValueTemplate::render($configured, $json));
		}

		$own = trim((string)($json['uuid'] ?? ''));
		if ($own !== '') {
			return $own;
		}

		$envelope = ($json['@self'] ?? null);
		if (is_array($envelope) === true && is_scalar($envelope['id'] ?? null) === true) {
			return trim((string)$envelope['id']);
		}

		return '';
	}//end targetOf()

	/**
	 * The enabled account the run acts as: `runAs`, else `triggeredBy`.
	 *
	 * @param array $context The run context.
	 *
	 * @return IUser The account.
	 *
	 * @throws RuntimeException When the run names nobody, or nobody usable.
	 */
	private function actingUser(array $context): IUser {
		$uid  = $this->actingUid(context: $context);
		$user = $this->userManager->get($uid);
		if ($user === null || $user->isEnabled() === false) {
			throw new RuntimeException(
				$this->l10n->t('This flow run acts as "%s", which is not an enabled user account.', [$uid])
			);
		}

		return $user;
	}//end actingUser()

	/**
	 * The uid the run acts as: `runAs`, else `triggeredBy`.
	 *
	 * @param array $context The run context.
	 *
	 * @return string The uid.
	 *
	 * @throws RuntimeException When the run names nobody.
	 */
	private function actingUid(array $context): string {
		foreach (['runAs', 'triggeredBy'] as $key) {
			$uid = trim((string)($context[$key] ?? ''));
			if ($uid !== '') {
				return $uid;
			}
		}

		throw new RuntimeException(
			$this->l10n->t('This flow run acts as nobody, so a tag step cannot tag anything. Set who the flow runs as.')
		);
	}//end actingUid()

	/**
	 * Check the update right on one object and add or remove its tag.
	 *
	 * @param array{uuid: string, tag: string} $change The object and the tag.
	 * @param array                            $config The step configuration.
	 * @param IUser                            $actor  The run identity.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the object cannot be loaded, may not be updated, or tagged.
	 */
	private function apply(array $change, array $config, IUser $actor): void {
		$this->requireUpdate(uuid: $change['uuid'], actor: $actor);

		// Nothing to do is not an error: no tag is assigned or unassigned, so
		// no tag event is raised and a tag-triggered flow cannot loop on itself.
		$hasTag = $this->tags->hasObjectTag(objectUuid: $change['uuid'], tagName: $change['tag']);
		if ($config['operation'] === 'remove') {
			if ($hasTag === true) {
				$this->tags->removeObjectTag(objectUuid: $change['uuid'], tagName: $change['tag']);
			}

			return;
		}

		if ($hasTag === false) {
			$this->addTag(change: $change, config: $config);
		}
	}//end apply()

	/**
	 * Add a tag the object does not carry yet, refused when it does not exist and may not be created.
	 *
	 * @param array{uuid: string, tag: string} $change The object and the tag.
	 * @param array                            $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the tag does not exist and the step may not create it.
	 */
	private function addTag(array $change, array $config): void {
		if ($this->config->mayCreate(config: $config) === false && in_array($change['tag'], $this->tags->getAllTags(), true) === false) {
			throw new RuntimeException(
				$this->l10n->t('The tag "%s" does not exist, and this step may not create it.', [$change['tag']])
			);
		}

		$this->tags->addObjectTag(objectUuid: $change['uuid'], tagName: $change['tag'], color: $this->config->colour(config: $config));
	}//end addTag()

	/**
	 * Refuse an object the run identity cannot load or may not update.
	 *
	 * @param string $uuid  The object uuid.
	 * @param IUser  $actor The run identity.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the object cannot be loaded or may not be updated.
	 */
	private function requireUpdate(string $uuid, IUser $actor): void {
		try {
			// Core loads the object as a lookup for the step, not a person opening it.
			$mayWrite = $this->rights->mayUpdateObject(uuid: $uuid, userId: $actor->getUID());
		} catch (Throwable $e) {
			$mayWrite = false;
		}

		if ($mayWrite === false) {
			throw new RuntimeException(
				$this->l10n->t('This flow run may not change object %s, so it cannot tag it.', [$uuid])
			);
		}
	}//end requireUpdate()

	/**
	 * What kind of step this is. Calls the register to tag.
	 *
	 * @return string The BPMN kind.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_SERVICE_TASK;
	}//end getKind()

	/**
	 * Where an author should look for this step.
	 *
	 * @return string The palette category.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function getCategory(): string {
		return IFlowNodeTaxonomy::CATEGORY_OBJECTS;
	}//end getCategory()
}//end class

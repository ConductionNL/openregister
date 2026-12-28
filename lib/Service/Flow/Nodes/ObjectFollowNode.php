<?php

/**
 * The "Follow an object" flow node: makes a user follow the object of each item.
 *
 * AS THE RUN'S IDENTITY, FOR A READER
 * -----------------------------------
 * The step acts as `runAs`, else the person who triggered the run, and needs
 * the right to update each object. The follower must be an enabled account
 * that may read the object, checked by loading the object as that account:
 * following something you may not read would announce changes you may not
 * see. A follower that fails either check is not an error of the run; the
 * item leaves with `_follow.outcome: refused` and its reason, as a sync of
 * watchers meets people who have left.
 *
 * Idempotent: an existing follow is kept (`present`); a configured `notify`
 * switch is applied to it.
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
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectFollowsInterface;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowWriteOutcomes;
use OCA\OpenRegister\Service\Flow\IFlowWriteSimulation;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\WorkflowEngine\IManager;
use RuntimeException;
use UnexpectedValueException;

/**
 * Makes the user an item names follow the item's object.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ObjectStepTarget is a stateless helper over its arguments.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A node names its form, items, call, rights and follow types.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
class ObjectFollowNode implements
	IFlowNode,
	IFlowNodeConfigKeys,
	IFlowNodeConfigForm,
	IFlowNodeTaxonomy,
	ObjectFollowNodeInterface,
	IFlowWriteSimulation
{

	/**
	 * What a dry run reports per follow outcome.
	 */
	private const WRITE_OUTCOMES = [
		'followed' => FlowWriteOutcomes::CREATED,
		'present'  => FlowWriteOutcomes::UNCHANGED,
		'refused'  => FlowWriteOutcomes::SKIPPED,
	];

	/**
	 * Set only while simulate() runs: the follow is decided but not written.
	 *
	 * @var boolean
	 */
	private bool $simulating = false;


	/**
	 * The step type this node answers to.
	 *
	 * @var string
	 */
	public const TYPE = 'openregister.object-follow';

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
	 * @param ObjectStepRights       $rights       Scopes the work to the run identity and checks update and read rights.
	 * @param FlowRunActor           $people       Resolves the run identity and the follower.
	 * @param ObjectFollowsInterface $follows      Reads and stores follows.
	 * @param FlowNodePresentation   $presentation Translations and the palette icon.
	 */
	public function __construct(
		private readonly ObjectStepRights $rights,
		private readonly FlowRunActor $people,
		private readonly ObjectFollowsInterface $follows,
		FlowNodePresentation $presentation,
	) {
		$this->l10n = $presentation->l10n;
		$this->urls = $presentation->urls;
	}//end __construct()

	/**
	 * The step type.
	 *
	 * @return string The node id.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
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
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Follow an object');
	}//end getDisplayName()

	/**
	 * The palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Make a user follow the object, so they hear about its changes. Users who may not read the object are skipped.');
	}//end getDescription()

	/**
	 * The palette icon.
	 *
	 * @return string The icon path.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/star.svg');
	}//end getIcon()

	/**
	 * Available in both flow scopes, as the object-write node is.
	 *
	 * @param int $scope The workflow engine scope.
	 *
	 * @return bool True when available.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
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
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return ['uuid', 'userId', 'notify'];
	}//end configKeys()

	/**
	 * The editor form.
	 *
	 * @return array<int, array<string, mixed>> The fields.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function configForm(): array {
		return [$this->objectField(), $this->userField(), $this->notifyField()];
	}//end configForm()

	/**
	 * The form field naming the object to follow.
	 *
	 * @return array<string, mixed>
	 */
	private function objectField(): array {
		return [
			'key' => 'uuid',
			'label' => $this->l10n->t('Object'),
			'type' => 'text',
			'help' => $this->l10n->t('Which object to follow. Leave empty for the object the step receives.'),
		];
	}//end objectField()

	/**
	 * The form field naming the account that follows.
	 *
	 * @return array<string, mixed>
	 */
	private function userField(): array {
		return [
			'key' => 'userId',
			'label' => $this->l10n->t('User'),
			'type' => 'text',
			'help' => $this->l10n->t('The account that follows the object. It can use fields of the item, such as {{watcher}}.'),
			'required' => true,
		];
	}//end userField()

	/**
	 * The form field switching notifications.
	 *
	 * @return array<string, mixed>
	 */
	private function notifyField(): array {
		return [
			'key' => 'notify',
			'label' => $this->l10n->t('Send notifications'),
			'type' => 'boolean',
			'help' => $this->l10n->t('Optional. Leave unset to keep the default, or an existing follow\'s choice.'),
		];
	}//end notifyField()

	/**
	 * Refuse a configuration the run could not act on.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		if (is_string($config['userId'] ?? null) === false || trim($config['userId']) === '') {
			throw new UnexpectedValueException($this->l10n->t('A follow step needs the user who follows.'));
		}

		$this->assertNotify(config: $config);
	}//end validateConfig()

	/**
	 * Refuse a "notify" that is neither a boolean, null nor left out.
	 *
	 * @param array<string, mixed> $config The step config.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When "notify" has another value.
	 */
	private function assertNotify(array $config): void {
		if (array_key_exists('notify', $config) === true && $config['notify'] !== null && is_bool($config['notify']) === false) {
			throw new UnexpectedValueException($this->l10n->t('"notify" is true, false or left out.'));
		}
	}//end assertNotify()

	/**
	 * Make each item's user follow its object; every item leaves with `_follow`.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The items, each with `_follow: {outcome, userId, reason?}`.
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run.
	 * @throws RuntimeException When the run has no identity, or may not change an object.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		if ($items === []) {
			return $items;
		}

		$this->validateConfig(config: $call->config);
		$actor = $this->people->user(context: $call->context, l10n: $this->l10n);

		return $this->rights->runAs($actor, fn (): array => $this->followAll(call: $call, actor: $actor));
	}//end execute()

	/**
	 * The items, each after its follow, as the run identity.
	 *
	 * @param FlowNodeCall $call  The input items, the step configuration and the run context.
	 * @param IUser        $actor The run identity.
	 *
	 * @return array The items, each with `_follow`.
	 *
	 * @throws RuntimeException When an item names no object, or the run may not change an object.
	 */
	private function followAll(FlowNodeCall $call, IUser $actor): array {
		$out = [];
		foreach ($call->items as $index => $item) {
			$json = ObjectStepTarget::jsonOf(item: $item);
			$uuid = ObjectStepTarget::uuidOf(json: $json, configured: ($call->config['uuid'] ?? null));
			$this->requireUuid(uuid: $uuid, index: $index);
			$this->requireChangeable(uuid: $uuid, actor: $actor);
			$userId          = ObjectStepTarget::rendered(template: $call->config['userId'], json: $json);
			$follower        = $this->people->enabled(uid: $userId);
			$json['_follow'] = ['userId' => $userId] + $this->follow(uuid: $uuid, follower: $follower, notify: ($call->config['notify'] ?? null));
			$out[]           = FlowItems::item(json: $json, options: new FlowItemOptions(fromItemIndex: (int)$index));
		}

		return $out;
	}//end followAll()

	/**
	 * Refuse an item that names no object to follow.
	 *
	 * @param string     $uuid  The object uuid the item resolved to.
	 * @param int|string $index The item's index.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the uuid is empty.
	 */
	private function requireUuid(string $uuid, int|string $index): void {
		if ($uuid === '') {
			throw new RuntimeException($this->l10n->t('Item %s names no object to follow: it has no uuid and the step names none.', [(string)$index]));
		}
	}//end requireUuid()

	/**
	 * Refuse an object this flow run may not change.
	 *
	 * @param string $uuid  The object uuid.
	 * @param IUser  $actor The account the flow runs as.
	 *
	 * @return void
	 */
	private function requireChangeable(string $uuid, IUser $actor): void {
		$refusal = $this->l10n->t('This flow run may not change object %s, so it cannot add a follower to it.', [$uuid]);
		$this->rights->requireUpdate(uuid: $uuid, actor: $actor, refusal: $refusal);
	}//end requireChangeable()

	/**
	 * Make one account follow one object, unless it may not.
	 *
	 * @param string    $uuid     The object uuid.
	 * @param IUser|null $follower The follower, or null when the item names no enabled account.
	 * @param bool|null $notify   The notify switch, or null for the default.
	 *
	 * @return array{outcome: string, reason?: string} `followed`, `present` or `refused`.
	 */
	private function follow(string $uuid, ?IUser $follower, ?bool $notify): array {
		if ($follower === null) {
			return ['outcome' => 'refused', 'reason' => 'not an enabled user account'];
		}

		$object = $this->rights->readableBy(uuid: $uuid, reader: $follower);
		if ($object === null) {
			return ['outcome' => 'refused', 'reason' => 'may not read the object'];
		}

		return $this->followReadable(
			userId: $follower->getUID(),
			follow: ['objectUuid' => $uuid, 'register' => (string)$object->getRegister(), 'schema' => (string)$object->getSchema(), 'notify' => $notify]
		);
	}//end follow()

	/**
	 * Make an account follow an object it may read; an existing follow only gets a new notify switch.
	 *
	 * @param string                                                                      $userId The follower.
	 * @param array{objectUuid: string, register: string, schema: string, notify: bool|null} $follow The follow to write.
	 *
	 * @return array{outcome: string} `followed` or `present`.
	 */
	private function followReadable(string $userId, array $follow): array {
		$present = $this->follows->isFollowing(userId: $userId, objectUuid: $follow['objectUuid']);
		if ($present === true && $follow['notify'] === null) {
			return ['outcome' => 'present'];
		}

		$this->restore(userId: $userId, follow: $follow);

		if ($present === true) {
			return ['outcome' => 'present'];
		}

		return ['outcome' => 'followed'];
	}//end followReadable()

	/**
	 * Write the follow, unless this is a dry run.
	 *
	 * @param string               $userId The follower.
	 * @param array<string, mixed> $follow The follow: objectUuid, register, schema, notify.
	 *
	 * @return void
	 */
	private function restore(string $userId, array $follow): void {
		if ($this->simulating === true) {
			return;
		}

		$this->follows->restoreFollow(userId: $userId, follow: $follow);
	}//end restore()

	/**
	 * What each item's follow would do, without writing: the same checks as a run, each item with `_follow` and `_write`.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The items, each with `_follow: {userId, outcome}` and the matching `_write` record.
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run.
	 * @throws RuntimeException When the run may not change an object, or an item names none.
	 *
	 * @spec openspec/changes/flow-follow-dry-run/specs/flow-object-notes-and-follows/spec.md#requirement-a-dry-run-reports-what-a-follow-step-would-do
	 */
	#[\Override]
	public function simulate(FlowNodeCall $call): array {
		$this->simulating = true;
		try {
			$items = $this->execute(call: $call);
		} finally {
			$this->simulating = false;
		}

		return array_map(fn (array $item): array => $this->marked(item: $item), $items);
	}//end simulate()

	/**
	 * The item with the `_write` record its `_follow` outcome stands for.
	 *
	 * @param array $item The item, with `_follow`.
	 *
	 * @return array The item, with `_write`.
	 */
	private function marked(array $item): array {
		$json   = (array)($item[FlowItems::JSON] ?? []);
		$follow = (array)($json['_follow'] ?? []);
		$reason = null;
		if (is_string($follow['reason'] ?? null) === true) {
			$reason = $follow['reason'];
		}

		$outcomes = new FlowWriteOutcomes();
		$json[FlowWriteOutcomes::ITEM_KEY] = $outcomes->withError(
			record: $outcomes->record(outcome: (self::WRITE_OUTCOMES[(string)($follow['outcome'] ?? '')] ?? FlowWriteOutcomes::SKIPPED)),
			error: $reason
		);
		$item[FlowItems::JSON] = $json;

		return $item;
	}//end marked()

	/**
	 * What kind of step this is. Calls the register to write.
	 *
	 * @return string The BPMN kind.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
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
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function getCategory(): string {
		return IFlowNodeTaxonomy::CATEGORY_OBJECTS;
	}//end getCategory()
}//end class

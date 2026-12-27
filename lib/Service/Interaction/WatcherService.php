<?php

/**
 * Watchers: following an object you do not own.
 *
 * A watcher is a per-user, per-object subscription stored outside the object.
 * It is the one place that decides who may subscribe, who may read the
 * subscriber list, and who may change somebody else's subscription, so the
 * controller, the render layer, the query lens and the notification dispatcher
 * cannot drift on those three answers.
 *
 * THE THREE PERMISSION POSTURES, and why each is what it is (ADR-010):
 *
 *  - WATCHING needs `read`. The caller has already proven it: every entry point
 *    resolves the object through ObjectService, which applies register RBAC and
 *    multitenancy, and an object the caller cannot read never resolves. So this
 *    service is handed an ObjectEntity the caller may read, and does not
 *    re-derive that.
 *  - LISTING the watchers needs `update`, checked here against the object's
 *    schema. Watching is a fact about the object's audience, so an editor may
 *    see it and an ordinary reader may not.
 *  - CHANGING somebody else's subscription needs `manage`. ADR-010 keeps the
 *    RBAC vocabulary to core's five verbs, so `manage` is not an RBAC verb and
 *    is enforced HERE, at the endpoint that performs the action, per ADR-010
 *    Rule 4. Its meaning is the one this codebase already uses for per-object
 *    administration: the object's owner, or an administrator, resolved through
 *    the same scope resolver the read side uses (through the Core access port) so the two cannot drift.
 *
 * A watcher may always remove themselves, whatever the posture above says.
 *
 * ONE FEATURE, NOT TWO (`merge-follow-and-favourites`). Every follow carries a
 * `notify` switch. A follow with it off is what a favourite was, so the star's
 * deprecated verbs land here too (`followQuietly()`), and only follows with it
 * on are handed to the notification dispatcher (`watcherUids()`).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Interaction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Interaction;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWatchMarkersInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Db\Watcher;
use OCA\OpenRegister\Notifications\Db\WatcherMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;

/**
 * The one subscription primitive: watch, unwatch, list, and heal.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) Sixteen, and each one has a caller that
 * no other method can serve: five are the API verbs, three subscribe on someone's behalf
 * (a mention, an assignment, the deprecated star), four are read by the render layer
 * (the marker, its notify switch, the count, and who may see the count), two are the
 * notification dispatcher's (resolve the audience, drop a watcher who lost read), one is
 * the deletion cleanup and one is the caller's uid. Splitting them would put the three permission
 * postures in more than one class, which is the drift this class exists to prevent.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The count is 51 against a threshold of
 * 50, and almost all of it is guard clauses: every public method is wrapped so a
 * subscription lookup can never take out an object read or a dispatch. Removing a branch
 * here means removing a fail-safe.
 */
class WatcherService implements WatcherServiceInterface, ObjectWatchMarkersInterface {

	/**
	 * What the current user follows, loaded once per request: uuid to whether
	 * that follow notifies.
	 *
	 * `@self.watching` is rendered on every row of every list, so reading it
	 * per row would be an N+1 on the hot read path. Null until first read.
	 *
	 * @var array<string, bool>|null
	 */
	private ?array $watchedByCallerMemo = null;

	/**
	 * Watcher counts per object uuid, loaded once per request.
	 *
	 * @var array<string, int>|null
	 */
	private ?array $countsMemo = null;

	/**
	 * Whether the grouped count map is complete, or hit its cap.
	 *
	 * @var boolean
	 */
	private bool $countsComplete = true;

	/**
	 * Exact watcher counts of the objects a list render primed, by uuid.
	 *
	 * @var array<string, int>
	 */
	private array $primedCounts = [];

	/**
	 * Constructor.
	 *
	 * @param WatcherStore $store The watcher rows, the schema lookups and the log.
	 * @param WatcherCaller $caller The signed-in user and their groups.
	 * @param PermissionCheckInterface $permissions The one RBAC evaluator.
	 * @param ObjectAccessInterface $scopeResolver The one definition of "admitted unconditionally".
	 */
	public function __construct(
		private readonly WatcherStore $store,
		private readonly WatcherCaller $caller,
		private readonly PermissionCheckInterface $permissions,
		private readonly ObjectAccessInterface $scopeResolver,
	) {
	}//end __construct()

	/**
	 * The calling user's uid.
	 *
	 * @return string|null The uid, or null when anonymous.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function callerUid(): ?string {
		return $this->caller->userSession->getUser()?->getUID();
	}//end callerUid()

	/**
	 * Subscribe the calling user to an object they may read.
	 *
	 * Idempotent: subscribing twice leaves one row, and writes nothing on the
	 * object itself — no audit entry, no version.
	 *
	 * `$notify` is the follow's notification switch: a bool sets it, null
	 * keeps what is there (and a new follow notifies).
	 *
	 * @param AddressedObject $target The object to follow, already resolved through RBAC, and how the caller addressed it.
	 * @param bool|null       $notify The notification switch, or null to keep it.
	 *
	 * @throws NotAuthorizedException When the caller is anonymous.
	 *
	 * @return Watcher The subscription.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	#[\Override]
	public function watch(AddressedObject $target, ?bool $notify = null): Watcher {
		return $this->store->mapper->subscribe(watcher: $this->newFollow(userId: $this->requireCaller(), target: $target), notify: $notify);
	}//end watch()

	/**
	 * Follow without notifications, unless the caller already follows.
	 *
	 * The deprecated star (`PUT .../favourite`) lands here for one release. A
	 * star used to be silent, so a new follow from it is quiet; but starring a
	 * case you already follow loudly must not mute it, so an existing follow
	 * is returned untouched.
	 *
	 * @param AddressedObject $target The object and how the caller addressed it.
	 *
	 * @throws NotAuthorizedException When the caller is anonymous.
	 *
	 * @return Watcher The follow as it now stands.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-star-an-object-without-changing-it
	 */
	public function followQuietlyAt(AddressedObject $target): Watcher {
		$uid = $this->requireCaller();

		$existing = $this->store->mapper->findOne(userId: $uid, objectUuid: $this->requireUuid(object: $target->object));
		if ($existing !== null) {
			return $existing;
		}

		return $this->store->mapper->subscribe(watcher: $this->newFollow(userId: $uid, target: $target), notify: false);
	}//end followQuietlyAt()

	/**
	 * Remove the calling user's own subscription.
	 *
	 * @param ObjectEntity $object The object to stop following.
	 *
	 * @throws NotAuthorizedException When the caller is anonymous.
	 *
	 * @return boolean True when a subscription was removed.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	#[\Override]
	public function unwatch(ObjectEntity $object): bool {
		$uid = $this->requireCaller();
		$uuid = $this->requireUuid(object: $object);

		$this->forgetMemos();

		return $this->store->mapper->unsubscribe(userId: $uid, objectUuid: $uuid);
	}//end unwatch()

	/**
	 * The watchers of one object, for a caller with `update`.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @throws NotAuthorizedException When the caller may not update the object.
	 *
	 * @return array<int, Watcher> The subscriptions, oldest first.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	#[\Override]
	public function listWatchers(ObjectEntity $object): array {
		$this->requireUpdate(object: $object);

		return $this->store->mapper->findByObject(objectUuid: $this->requireUuid(object: $object));
	}//end listWatchers()

	/**
	 * Subscribe another user, for a caller with `manage`.
	 *
	 * @param AddressedObject $target The object and how the caller addressed it.
	 * @param string          $userId The user to subscribe.
	 *
	 * @throws NotAuthorizedException When the caller may not manage the object.
	 *
	 * @return Watcher The subscription.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	#[\Override]
	public function addWatcher(AddressedObject $target, string $userId): Watcher {
		$this->requireManage(object: $target->object);

		return $this->store->mapper->subscribe(watcher: $this->newFollow(userId: $userId, target: $target));
	}//end addWatcher()

	/**
	 * Subscribe a principal who was NAMED in a timeline entry.
	 *
	 * WHY THIS IS NOT `addWatcher()`. That method is an administrative act:
	 * one person deciding that another will follow an object, which is why it
	 * asks for `manage`. A mention is not that. The person doing it is a
	 * handler who just wrote an entry on this object, and the authorisation
	 * that matters is the MENTIONED principal's own: they are subscribed only
	 * when they may already read the object, and that is decided by the caller
	 * before this method runs (see EntryMentionService). Requiring `manage`
	 * here would mean only an owner could ever name a colleague in a note,
	 * which is the opposite of what a mention is for.
	 *
	 * Idempotent, like every other subscribe: naming somebody twice leaves one
	 * row and writes nothing on the object.
	 *
	 * @param AddressedObject $target The object the entry hangs on, and how the caller addressed it.
	 * @param string          $userId The principal who was named, already checked for read access.
	 *
	 * @return Watcher The subscription.
	 *
	 * @throws NotAuthorizedException When the object carries no uuid to hang the row on.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function subscribeMentioned(AddressedObject $target, string $userId): Watcher {
		return $this->store->mapper->subscribe(watcher: $this->newFollow(userId: $userId, target: $target));
	}//end subscribeMentioned()

	/**
	 * Make an assignee follow the object, with notifications on.
	 *
	 * Being assigned something means hearing about it, so an existing quiet
	 * follow is switched on. Like `subscribeMentioned()` this is not
	 * `addWatcher()`: the act is the assignment, not one person deciding for
	 * another, and the caller has checked that the assignee may read the
	 * object (AssigneeFollowListener does, through the same read check a
	 * mention uses). Public, so an app whose assignment is not an object
	 * property (a task, a workflow step) can call it.
	 *
	 * @param AddressedObject $target The assigned object and how the caller addressed it.
	 * @param string          $userId The assignee, already checked for read access.
	 *
	 * @return Watcher The follow.
	 *
	 * @throws NotAuthorizedException When the object carries no uuid to hang the row on.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-being-assigned-an-object-follows-it-with-notifications-on
	 */
	#[\Override]
	public function followAssigned(AddressedObject $target, string $userId): Watcher {
		return $this->store->mapper->subscribe(watcher: $this->newFollow(userId: $userId, target: $target), notify: true);
	}//end followAssigned()

	/**
	 * Make the assignee follow the object, with notifications on: `followAssigned()` addressed
	 * by the object's own register and schema.
	 *
	 * @param ObjectEntity $object The assigned object.
	 * @param string       $userId The assignee, already checked for read access.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the object carries no uuid to hang the row on.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-being-assigned-an-object-follows-it-with-notifications-on
	 */
	#[\Override]
	public function followAssignee(ObjectEntity $object, string $userId): void {
		$target = new AddressedObject(object: $object, register: (string) $object->getRegister(), schema: (string) $object->getSchema());
		$this->followAssigned(target: $target, userId: $userId);
	}//end followAssignee()

	/**
	 * Remove another user's subscription.
	 *
	 * A watcher removing THEMSELVES needs nothing beyond being that watcher;
	 * removing anybody else needs `manage`.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string $userId The user whose subscription is removed.
	 *
	 * @throws NotAuthorizedException When the caller is neither that user nor a manager.
	 *
	 * @return boolean True when a subscription was removed.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	#[\Override]
	public function removeWatcher(ObjectEntity $object, string $userId): bool {
		if ($this->callerUid() !== $userId) {
			$this->requireManage(object: $object);
		}

		$this->forgetMemos();

		return $this->store->mapper->unsubscribe(
			userId: $userId,
			objectUuid: $this->requireUuid(object: $object)
		);
	}//end removeWatcher()

	/**
	 * Whether the calling user watches one object.
	 *
	 * Backed by the per-request set, so rendering a page of objects costs one
	 * query rather than one per row.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return boolean True when the caller watches it.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	#[\Override]
	public function isWatchedByCaller(string $objectUuid): bool {
		if ($objectUuid === '') {
			return false;
		}

		return array_key_exists($objectUuid, $this->watchedSetForCaller());
	}//end isWatchedByCaller()

	/**
	 * Whether the calling user's follow of one object notifies them.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return boolean|null The switch, or null when the caller does not follow it.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	#[\Override]
	public function notifyForCaller(string $objectUuid): ?bool {
		if ($objectUuid === '') {
			return null;
		}

		return ($this->watchedSetForCaller()[$objectUuid] ?? null);
	}//end notifyForCaller()

	/**
	 * What the caller follows, with each follow's notify switch.
	 *
	 * Private: the `_watching=true` lens is an `EXISTS` in the query
	 * (SearchQueryHandler explains why), so the only caller of this is the
	 * per-request memo below.
	 *
	 * @return array<string, bool> Uuid to notify; empty when anonymous.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	private function followsOfCaller(): array {
		$uid = $this->callerUid();
		if ($uid === null || $uid === '') {
			return [];
		}

		try {
			return $this->store->mapper->notifyMapForUser(userId: $uid);
		} catch (\Throwable $e) {
			$this->store->logger->warning(
				sprintf('[WatcherService] follow lookup failed for "%s": %s', $uid, $e->getMessage())
			);
			return [];
		}
	}//end followsOfCaller()

	/**
	 * How many users watch one object.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return integer The watcher count.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	#[\Override]
	public function watcherCount(string $objectUuid): int {
		if ($objectUuid === '') {
			return 0;
		}

		return ($this->knownCount(objectUuid: $objectUuid) ?? $this->countOneObject(objectUuid: $objectUuid));
	}//end watcherCount()

	/**
	 * An object's watcher count as this request already knows it: primed, or from the count map.
	 *
	 * @param string $objectUuid The object's uuid, not empty.
	 *
	 * @return integer|null The count, or null when the capped map did not load this object.
	 */
	private function knownCount(string $objectUuid): ?int {
		if (array_key_exists($objectUuid, $this->primedCounts) === true) {
			return $this->primedCounts[$objectUuid];
		}

		$counts = $this->countMap();
		if (array_key_exists($objectUuid, $counts) === true) {
			return $counts[$objectUuid];
		}

		// Absent from a COMPLETE map means "nobody watches it", which is a real
		// zero. Absent from a map that hit its cap means "not loaded", and the
		// only honest answer is to go and count that one object.
		if ($this->countsComplete === true) {
			return 0;
		}

		return null;
	}//end knownCount()

	/**
	 * Count the watchers of one object with its own query; zero, logged, when the count fails.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return integer The watcher count.
	 */
	private function countOneObject(string $objectUuid): int {
		try {
			return (int)array_sum($this->store->mapper->countsForObjects(objectUuids: [$objectUuid]));
		} catch (\Throwable $e) {
			$this->store->logger->warning(
				sprintf('[WatcherService] watcher count failed for "%s": %s', $objectUuid, $e->getMessage())
			);
			return 0;
		}
	}//end countOneObject()

	/**
	 * Count the watchers of a page of objects in one indexed query, so watcherCount() answers them from memory.
	 *
	 * Exact for every primed uuid (absent from the answer means nobody watches it),
	 * so a page never falls back to one count per row once the whole-table map is
	 * past its cap, and never groups the whole table for a page. A failed count
	 * leaves the uuids to watcherCount()'s own path.
	 *
	 * @param list<string> $objectUuids The objects' uuids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	#[\Override]
	public function primeWatcherCounts(array $objectUuids): void {
		$wanted = $this->unprimed(objectUuids: $objectUuids);
		if ($wanted === []) {
			return;
		}

		try {
			$counts = $this->store->mapper->countsForObjects(objectUuids: $wanted);
		} catch (\Throwable $e) {
			$this->store->logger->warning(sprintf('[WatcherService] watcher counts for a page failed: %s', $e->getMessage()));
			return;
		}

		foreach ($wanted as $uuid) {
			$this->primedCounts[$uuid] = ($counts[$uuid] ?? 0);
		}
	}//end primeWatcherCounts()

	/**
	 * The distinct, non-empty uuids whose watcher count is not primed yet.
	 *
	 * @param list<string> $objectUuids The objects' uuids.
	 *
	 * @return list<string> The uuids still to count, in first-seen order.
	 */
	private function unprimed(array $objectUuids): array {
		return array_values(array_filter(
			array_unique($objectUuids),
			fn (string $uuid): bool => $uuid !== '' && array_key_exists($uuid, $this->primedCounts) === false
		));
	}//end unprimed()

	/**
	 * Whether the caller may see an object's watcher list and its count.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return boolean True when the caller has `update` on the object's schema.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	#[\Override]
	public function maySeeWatchers(ObjectEntity $object): bool {
		$ask = $this->updateAsk(object: $object);
		if ($ask === null) {
			return false;
		}

		try {
			return $this->permissions->hasPermission(ask: $ask);
		} catch (\Throwable $e) {
			return false;
		}
	}//end maySeeWatchers()

	/**
	 * The question whether the caller has `update` on the object's schema; null without a schema.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return PermissionAsk|null The ask, or null when the schema cannot be read.
	 */
	private function updateAsk(ObjectEntity $object): ?PermissionAsk {
		try {
			$schema = $this->store->schemaMapper->find(id: $object->getSchema(), _rbac: false, _multitenancy: false);
			return (new PermissionAsk(schema: $schema, action: 'update'))
				->askedBy(userId: null, objectOwner: $object->getOwner())
				->about(object: $object, register: null);
		} catch (\Throwable $e) {
			// No schema, no verdict, and the fail-closed answer hides the count.
			return null;
		}
	}//end updateAsk()

	/**
	 * The uids following one object with notifications on, for the dispatcher.
	 *
	 * A quiet follow (a former favourite, or a follower who switched
	 * notifications off) is left out here and nowhere else.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return array<int, string> The uids to notify.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-rule-may-address-the-objects-watchers
	 */
	#[\Override]
	public function watcherUids(string $objectUuid): array {
		if ($objectUuid === '') {
			return [];
		}

		try {
			$rows = $this->store->mapper->findNotifyingByObject(objectUuid: $objectUuid);
		} catch (\Throwable $e) {
			$this->store->logger->warning(
				sprintf('[WatcherService] watcher lookup failed for "%s": %s', $objectUuid, $e->getMessage())
			);
			return [];
		}

		return self::distinctUids(rows: $rows);
	}//end watcherUids()

	/**
	 * The distinct, non-empty user ids of watcher rows, in first-seen order.
	 *
	 * @param array<int, Watcher> $rows The watcher rows.
	 *
	 * @return array<int, string> The uids.
	 */
	private static function distinctUids(array $rows): array {
		$uids = [];
		foreach ($rows as $row) {
			$uid = (string)$row->getUserId();
			if ($uid !== '') {
				$uids[] = $uid;
			}
		}

		return array_values(array_unique($uids));
	}//end distinctUids()

	/**
	 * Drop a watcher who may no longer read the object.
	 *
	 * Called by the recipient resolver at dispatch time. Checking there, and
	 * not only at subscribe time, is what keeps a sensitive case from reaching
	 * a user whose group membership changed after they subscribed. Best-effort:
	 * a failed prune must never take out a dispatch, and the user still
	 * receives nothing either way because the caller drops them from the
	 * recipient list first.
	 *
	 * @param string $objectUuid The object's uuid.
	 * @param array<int, string> $userIds The users to unsubscribe.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-rule-may-address-the-objects-watchers
	 */
	#[\Override]
	public function dropWatchers(string $objectUuid, array $userIds): void {
		foreach ($userIds as $userId) {
			if (is_string($userId) === false || $userId === '') {
				continue;
			}

			try {
				$this->store->mapper->unsubscribe(userId: $userId, objectUuid: $objectUuid);
			} catch (\Throwable $e) {
				$this->store->logger->warning(
					sprintf('[WatcherService] could not drop watcher "%s": %s', $userId, $e->getMessage())
				);
			}
		}

		$this->forgetMemos();
	}//end dropWatchers()

	/**
	 * Remove every subscription on a deleted object.
	 *
	 * @param string $objectUuid The deleted object's uuid.
	 *
	 * @return integer How many subscriptions were removed.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-deleting-an-object-removes-its-watchers
	 */
	#[\Override]
	public function cleanupForObject(string $objectUuid): int {
		if ($objectUuid === '') {
			return 0;
		}

		$this->forgetMemos();

		return $this->store->mapper->deleteByObject(objectUuid: $objectUuid);
	}//end cleanupForObject()

	/**
	 * Every follow a user holds, oldest first, as portable arrays.
	 *
	 * @param string $userId The user; an empty uid holds none.
	 *
	 * @return list<array{objectUuid: string, register: string|null, schema: string|null, notify: bool|null}> The follows.
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	#[\Override]
	public function followsOf(string $userId): array {
		if ($userId === '') {
			return [];
		}

		$follows = [];
		foreach ($this->store->mapper->findByUser(userId: $userId) as $follow) {
			$follows[] = [
				'objectUuid' => $follow->getObjectUuid(),
				'register' => $follow->getRegister(),
				'schema' => $follow->getSchema(),
				'notify' => $follow->getNotify(),
			];
		}

		return $follows;
	}//end followsOf()

	/**
	 * Whether a user follows an object.
	 *
	 * @param string $userId     The user.
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return boolean True when the follow exists.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	#[\Override]
	public function isFollowing(string $userId, string $objectUuid): bool {
		return $this->store->mapper->findOne(userId: $userId, objectUuid: $objectUuid) !== null;
	}//end isFollowing()

	/**
	 * Store a follow as a portable array holds it; an existing follow only takes the notify switch.
	 *
	 * @param string $userId The follower.
	 * @param array{objectUuid: string, register?: string|null, schema?: string|null, notify?: bool|null} $follow The follow.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	#[\Override]
	public function restoreFollow(string $userId, array $follow): void {
		$row = new Watcher();
		$row->setUserId($userId);
		$row->setObjectUuid((string) $follow['objectUuid']);
		$row->setRegister($follow['register'] ?? null);
		$row->setSchema($follow['schema'] ?? null);

		$this->store->mapper->subscribe(watcher: $row, notify: ($follow['notify'] ?? null));
	}//end restoreFollow()

	/**
	 * Remove one user's follow of one object.
	 *
	 * @param string $userId     The follower.
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return boolean True when a follow was removed.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	#[\Override]
	public function forgetFollow(string $userId, string $objectUuid): bool {
		return $this->store->mapper->unsubscribe(userId: $userId, objectUuid: $objectUuid);
	}//end forgetFollow()

	/**
	 * Drop the per-request memos after a write.
	 *
	 * Both memos answer "as of the start of this request". A write during the
	 * request makes both of them wrong, and a stale follow marker on the very
	 * response that confirms the follow is the one bug a reader would report.
	 *
	 * @return void
	 */
	private function forgetMemos(): void {
		$this->watchedByCallerMemo = null;
		$this->countsMemo = null;
		$this->primedCounts = [];
	}//end forgetMemos()

	/**
	 * The per-request map of what the caller follows.
	 *
	 * @return array<string, bool> Uuid to whether that follow notifies.
	 */
	private function watchedSetForCaller(): array {
		if ($this->watchedByCallerMemo !== null) {
			return $this->watchedByCallerMemo;
		}

		$this->watchedByCallerMemo = $this->followsOfCaller();

		return $this->watchedByCallerMemo;
	}//end watchedSetForCaller()

	/**
	 * The per-request map of watcher counts.
	 *
	 * @return array<string, int> Uuid to count.
	 */
	private function countMap(): array {
		if ($this->countsMemo !== null) {
			return $this->countsMemo;
		}

		$counts = $this->loadCountMap();

		$this->countsComplete = (count($counts) < WatcherMapperInterface::COUNT_MAP_LIMIT);
		$this->countsMemo = $counts;

		return $counts;
	}//end countMap()

	/**
	 * Read the capped whole-table map of watcher counts; empty, logged, when the read fails.
	 *
	 * @return array<string, int> Uuid to count.
	 */
	private function loadCountMap(): array {
		try {
			return $this->store->mapper->countsByObject();
		} catch (\Throwable $e) {
			$this->store->logger->warning(
				sprintf('[WatcherService] watcher count map failed: %s', $e->getMessage())
			);
			return [];
		}
	}//end loadCountMap()

	/**
	 * The calling uid, or a refusal.
	 *
	 * @throws NotAuthorizedException When there is no session user.
	 *
	 * @return string The uid.
	 */
	private function requireCaller(): string {
		$uid = $this->callerUid();
		if ($uid === null || $uid === '') {
			throw new NotAuthorizedException(message: 'Watching an object requires a signed-in user');
		}

		return $uid;
	}//end requireCaller()

	/**
	 * An unsaved follow of one user on the addressed object, carrying the
	 * register and schema as addressed. Drops this request's memos, since a
	 * subscribe follows.
	 *
	 * @param string          $userId The following user.
	 * @param AddressedObject $target The object and how the caller addressed it.
	 *
	 * @throws NotAuthorizedException When the object carries no uuid.
	 *
	 * @return Watcher The follow, without a notify switch.
	 */
	private function newFollow(string $userId, AddressedObject $target): Watcher {
		$uuid = $this->requireUuid(object: $target->object);

		$this->forgetMemos();

		$follow = self::follow(userId: $userId, objectUuid: $uuid);
		$follow->setRegister($target->register);
		$follow->setSchema($target->schema);

		return $follow;
	}//end newFollow()

	/**
	 * An unsaved follow of one user on one object, for the mapper to subscribe.
	 *
	 * @param string $userId The following user.
	 * @param string $objectUuid The followed object's uuid.
	 *
	 * @return Watcher The follow, without register, schema or notify switch.
	 */
	private static function follow(string $userId, string $objectUuid): Watcher {
		$follow = new Watcher();
		$follow->setUserId($userId);
		$follow->setObjectUuid($objectUuid);
		return $follow;
	}//end follow()

	/**
	 * The object's uuid, or a refusal.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @throws NotAuthorizedException When the object carries no uuid.
	 *
	 * @return string The uuid.
	 */
	private function requireUuid(ObjectEntity $object): string {
		$uuid = (string)$object->getUuid();
		if ($uuid === '') {
			throw new NotAuthorizedException(message: 'This object cannot be watched');
		}

		return $uuid;
	}//end requireUuid()

	/**
	 * Require `update` on the object's schema.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @throws NotAuthorizedException When the caller may not update it.
	 *
	 * @return void
	 */
	private function requireUpdate(ObjectEntity $object): void {
		if ($this->maySeeWatchers(object: $object) === false) {
			throw new NotAuthorizedException(
				message: 'Only a user who may edit this object can see who follows it'
			);
		}
	}//end requireUpdate()

	/**
	 * Require `manage`: the object's owner, or an administrator.
	 *
	 * ADR-010 Rule 4 — `manage` is not one of core's five verbs, so RBAC cannot
	 * decide it and the acting endpoint must. This is that decision, taken
	 * through the same resolver the read side uses.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @throws NotAuthorizedException When the caller is neither owner nor admin.
	 *
	 * @return void
	 */
	private function requireManage(ObjectEntity $object): void {
		if ($this->scopeResolver->admitsUnconditionally(
			userId: $this->callerUid(),
			userGroups: $this->callerGroupIds(),
			objectOwner: $object->getOwner(),
			authorization: $object->getAuthorization()
		) === false
		) {
			throw new NotAuthorizedException(
				message: 'Only the owner or an administrator may change who follows this object'
			);
		}
	}//end requireManage()

	/**
	 * The group ids of the signed-in caller; none without a session user.
	 *
	 * @return array<int, string> The caller's group ids.
	 */
	private function callerGroupIds(): array {
		$user = $this->caller->userSession->getUser();
		if ($user === null) {
			return [];
		}

		return $this->caller->groupManager->getUserGroupIds($user);
	}//end callerGroupIds()
}//end class

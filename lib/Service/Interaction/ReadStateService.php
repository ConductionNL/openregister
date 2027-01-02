<?php

/**
 * Read state: what you have already seen, and what has moved since.
 *
 * The one place that decides who may read and write a read state, what opening
 * an object clears, and what a write invalidates. The controller, the render
 * layer, the query lens and the invalidation listener all come through here, so
 * they cannot drift on those answers.
 *
 * THE PERMISSION POSTURE, and why it is the short one (ADR-005). A read state
 * is private to one user and is never shared, so there is exactly one rule:
 * **a caller may read and write their OWN read state and nobody else's.** There
 * is no `manage` escape and no admin override, because a read state is not a
 * fact about the object, it is a fact about the person. An administrator who
 * could mark an object read for somebody else could make a badge lie to them.
 *
 * READING THE OBJECT IS STILL GATED, and not here. Every entry point is handed
 * an ObjectEntity that the caller already resolved through ObjectService, which
 * applies register RBAC and multitenancy. An object the caller cannot read never
 * resolves, so this service is never asked about one.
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
 * @spec openspec/specs/object-read-state/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Interaction;

use DateTime;
use DateTimeInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReadStateCleanupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectUnreadMarkerInterface;
use OCA\OpenRegister\Db\ObjectReadState;
use OCA\OpenRegister\Db\ObjectReadStateMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadStateServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\UnreadCountsInterface;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Mark seen, mark unread, invalidate, and count what is unread on the tabs.
 *
 */
class ReadStateService implements ReadStateServiceInterface, ObjectUnreadMarkerInterface, ObjectReadStateCleanupInterface {

	/**
	 * The uuids the current user has already seen, loaded once per request.
	 *
	 * `@self.unread` is rendered on every row of every list, so reading it per
	 * row would be an N+1 on the hot read path. Null until first read.
	 *
	 * @var array<string, bool>|null
	 */
	private ?array $seenByCallerMemo = null;

	/**
	 * Whether the caller has seen each object a list render primed, by uuid.
	 *
	 * Exact for every primed uuid, where the seen set above stops at its cap.
	 *
	 * @var array<string, bool>
	 */
	private array $primedSeen = [];

	/**
	 * Constructor.
	 *
	 * @param ObjectReadStateMapperInterface $mapper The read-state rows.
	 * @param IUserSession $userSession Resolves the calling user.
	 * @param UnreadCountsInterface $counter Counts what is unread on the tabs.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly ObjectReadStateMapperInterface $mapper,
		private readonly IUserSession $userSession,
		private readonly UnreadCountsInterface $counter,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The calling user's uid.
	 *
	 * @return string|null The uid, or null when anonymous.
	 *
	 * @spec openspec/specs/object-read-state/spec.md
	 */
	#[\Override]
	public function callerUid(): ?string {
		return $this->userSession->getUser()?->getUID();

	}//end callerUid()

	/**
	 * Record that the calling user has now seen an object.
	 *
	 * Idempotent, and writes nothing on the object itself: no audit entry, no
	 * version.
	 *
	 * @param AddressedObject $target      The object, already resolved through RBAC, and how the caller addressed it.
	 * @param string|null     $subResource A sub-resource that was opened, when one was.
	 *
	 * @throws NotAuthorizedException When the caller is anonymous.
	 *
	 * @return ObjectReadState The stored read state.
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-an-object-carries-a-read-state-per-user-req-ors-001
	 */
	#[\Override]
	public function markRead(AddressedObject $target, ?string $subResource = null): ObjectReadState {
		$now = new DateTime();

		$sighting = new ObjectReadState();
		$sighting->setUserId($this->requireCaller());
		$sighting->setObjectUuid($this->requireUuid(object: $target->object));
		$sighting->setRegister($target->register);
		$sighting->setSchema($target->schema);
		$sighting->setLastSeenAt($now);
		if ($subResource !== null && $subResource !== '') {
			$sighting->setSubSeen([$subResource => $now->format(DateTimeInterface::ATOM)]);
		}

		$this->forgetMemo();

		return $this->mapper->markSeen(sighting: $sighting);
	}//end markRead()

	/**
	 * Put an object back to unread for the calling user.
	 *
	 * It stays read for everybody else: the row this removes is nobody's but
	 * the caller's.
	 *
	 * @param ObjectEntity $object The object, already resolved through RBAC.
	 *
	 * @throws NotAuthorizedException When the caller is anonymous.
	 *
	 * @return boolean True when a read state was removed.
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-an-object-carries-a-read-state-per-user-req-ors-001
	 */
	#[\Override]
	public function markUnread(ObjectEntity $object): bool {
		$uid = $this->requireCaller();
		$uuid = $this->requireUuid(object: $object);

		$this->forgetMemo();

		return $this->mapper->markUnread(userId: $uid, objectUuid: $uuid);

	}//end markUnread()

	/**
	 * One user's own read state, and nobody else's.
	 *
	 * The `$userId` argument exists so the refusal is explicit at the one place
	 * that could otherwise leak: a caller naming somebody else is refused rather
	 * than silently answered about themselves, which would be a lie.
	 *
	 * @param ObjectEntity $object The object, already resolved through RBAC.
	 * @param string|null $userId The user asked about, or null for the caller.
	 *
	 * @throws NotAuthorizedException When the caller asks about another user.
	 *
	 * @return ObjectReadState|null The row, or null when the object is unread.
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-an-object-carries-a-read-state-per-user-req-ors-001
	 */
	#[\Override]
	public function readStateFor(ObjectEntity $object, ?string $userId = null): ?ObjectReadState {
		$uid = $this->requireCaller();
		$this->refuseAnotherUser(userId: $userId, uid: $uid);

		return $this->mapper->findOne(userId: $uid, objectUuid: $this->requireUuid(object: $object));

	}//end readStateFor()

	/**
	 * Refuse a question about somebody other than the caller.
	 *
	 * @param string|null $userId The user asked about, or null (or '') for the caller.
	 * @param string      $uid    The caller's uid.
	 *
	 * @throws NotAuthorizedException When another user is named.
	 *
	 * @return void
	 */
	private function refuseAnotherUser(?string $userId, string $uid): void {
		if ($userId !== null && $userId !== '' && $userId !== $uid) {
			throw new NotAuthorizedException(
				message: 'A read state is private to the user it belongs to'
			);
		}

	}//end refuseAnotherUser()

	/**
	 * Whether an object is unread for the calling user.
	 *
	 * Unread is the ABSENCE of a row, answered from the per-request seen set so
	 * that rendering a page of objects costs one query rather than one per row.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return boolean True when the caller has not seen the object since its last change.
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	#[\Override]
	public function isUnreadForCaller(string $objectUuid): bool {
		if ($objectUuid === '') {
			return false;
		}

		if (array_key_exists($objectUuid, $this->primedSeen) === true) {
			return $this->primedSeen[$objectUuid] === false;
		}

		return isset($this->seenSetForCaller()[$objectUuid]) === false;

	}//end isUnreadForCaller()

	/**
	 * Ask whether the caller has seen a page of objects, in one indexed query per 1000 uuids.
	 *
	 * Then isUnreadForCaller() answers those uuids without loading the caller's
	 * whole seen set (up to SEEN_SET_LIMIT uuids), and exactly, where that set
	 * stops at its cap. Anonymous callers and a failed lookup prime nothing, so
	 * the existing path answers.
	 *
	 * @param list<string> $objectUuids The objects' uuids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	#[\Override]
	public function primeUnreadMarkers(array $objectUuids): void {
		$uid    = $this->callerUid();
		$wanted = $this->unprimedUuids(objectUuids: $objectUuids);
		if ($uid === null || $uid === '' || $wanted === []) {
			return;
		}

		$unread = $this->unreadSet(uid: $uid, wanted: $wanted);
		if ($unread !== null) {
			$this->primeSeen(wanted: $wanted, unread: $unread);
		}
	}//end primeUnreadMarkers()

	/**
	 * Prime the read state of each wanted uuid: seen unless it is among the unread ones.
	 *
	 * @param array $wanted The uuids looked up.
	 * @param array $unread The unread uuids as keys.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	private function primeSeen(array $wanted, array $unread): void {
		foreach ($wanted as $uuid) {
			$this->primedSeen[$uuid] = (isset($unread[$uuid]) === false);
		}
	}//end primeSeen()

	/**
	 * The distinct, non-empty uuids whose read state is not primed yet.
	 *
	 * @param array $objectUuids The uuids of a page.
	 *
	 * @return array The uuids to look up, re-indexed.
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	private function unprimedUuids(array $objectUuids): array {
		return array_values(
			array_filter(
				array_unique($objectUuids),
				fn (string $uuid): bool => $uuid !== '' && array_key_exists($uuid, $this->primedSeen) === false
			)
		);
	}//end unprimedUuids()

	/**
	 * The uuids among the wanted ones that the user has not read, looked up a thousand at a time.
	 *
	 * @param string $uid    The user id.
	 * @param array  $wanted The uuids to look up.
	 *
	 * @return array|null The unread uuids as keys, or null (logged) when the lookup failed.
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	private function unreadSet(string $uid, array $wanted): ?array {
		try {
			$unread = [];
			foreach (array_chunk($wanted, 1000) as $chunk) {
				$unread += array_fill_keys($this->mapper->unreadAmong(userId: $uid, objectUuids: $chunk), true);
			}

			return $unread;
		} catch (\Throwable $e) {
			$this->logger->warning(sprintf('[ReadStateService] read state for a page failed for "%s": %s', $uid, $e->getMessage()));
			return null;
		}
	}//end unreadSet()

	/**
	 * How many entries of each sub-resource are unread for the calling user.
	 *
	 * One map, from one read state row plus the object's own body, so a page
	 * renders every tab badge without a call per tab. A sub-resource the schema
	 * does not declare is absent from the map rather than zero, because "no
	 * badge" and "a badge reading nought" are different claims.
	 *
	 * @param ObjectEntity $object The object being rendered.
	 *
	 * @return array<string, int> Sub-resource name to its unread count.
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	#[\Override]
	public function unreadCounts(ObjectEntity $object): array {
		$uid = $this->callerUid();
		$uuid = (string)$object->getUuid();
		if ($uid === null || $uid === '' || $uuid === '') {
			return [];
		}

		$state = $this->mapper->findOne(userId: $uid, objectUuid: $uuid);

		return $this->counter->countsFor(
			object: $object,
			lastSeenAt: $state?->getLastSeenAt(),
			subSeen: ($state?->getSubSeen() ?? [])
		);

	}//end unreadCounts()

	/**
	 * A write happened: everybody but the actor has something new to see.
	 *
	 * Called by the invalidation listener, which has already asked the evaluator
	 * whether the change was substantive. Kept separate from that question so
	 * the listener stays a wire and this stays the one write.
	 *
	 * @param string $objectUuid The changed object's uuid.
	 * @param string|null $actorUid The user who made the change, whose own read
	 *                              state survives. Null for a system write.
	 *
	 * @return integer How many read states were invalidated.
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-an-object-carries-a-read-state-per-user-req-ors-001
	 */
	#[\Override]
	public function invalidate(string $objectUuid, ?string $actorUid = null): int {
		if ($objectUuid === '') {
			return 0;
		}

		$this->forgetMemo();

		try {
			return $this->mapper->invalidate(objectUuid: $objectUuid, exceptUserId: $actorUid);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[ReadStateService] invalidation failed for %s: %s', $objectUuid, $e->getMessage())
			);
			return 0;
		}

	}//end invalidate()

	/**
	 * The object is gone, so nothing about it is unread.
	 *
	 * @param string $objectUuid The deleted object's uuid.
	 *
	 * @return integer How many read states were removed.
	 *
	 * @spec openspec/specs/object-read-state/spec.md
	 */
	#[\Override]
	public function cleanupForObject(string $objectUuid): int {
		if ($objectUuid === '') {
			return 0;
		}

		$this->forgetMemo();

		try {
			return $this->mapper->deleteByObject(objectUuid: $objectUuid);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[ReadStateService] cleanup failed for %s: %s', $objectUuid, $e->getMessage())
			);
			return 0;
		}

	}//end cleanupForObject()

	/**
	 * Drop the per-request seen set.
	 *
	 * Public because the write path calls it: a save inside the same request as
	 * a read must not answer the marker from a set taken before the write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-read-state/spec.md
	 */
	public function forgetMemo(): void {
		$this->seenByCallerMemo = null;
		$this->primedSeen = [];

	}//end forgetMemo()

	/**
	 * The calling user's seen set, loaded once per request.
	 *
	 * @return array<string, bool> Seen uuid to true.
	 */
	private function seenSetForCaller(): array {
		if ($this->seenByCallerMemo !== null) {
			return $this->seenByCallerMemo;
		}

		$uid = $this->callerUid();
		if ($uid === null || $uid === '') {
			$this->seenByCallerMemo = [];
			return $this->seenByCallerMemo;
		}

		$this->seenByCallerMemo = $this->loadSeenSet(uid: $uid);

		return $this->seenByCallerMemo;

	}//end seenSetForCaller()

	/**
	 * One user's seen set as the mapper holds it; empty, with a warning, when the lookup fails.
	 *
	 * @param string $uid The user.
	 *
	 * @return array<string, bool> Seen uuid to true.
	 */
	private function loadSeenSet(string $uid): array {
		try {
			return array_fill_keys($this->mapper->uuidsForUser(userId: $uid), true);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[ReadStateService] seen set lookup failed for "%s": %s', $uid, $e->getMessage())
			);
			return [];
		}
	}//end loadSeenSet()


	/**
	 * The calling user's uid, or a refusal.
	 *
	 * @throws NotAuthorizedException When the caller is anonymous.
	 *
	 * @return string The uid.
	 */
	private function requireCaller(): string {
		$uid = $this->callerUid();
		if ($uid === null || $uid === '') {
			throw new NotAuthorizedException(message: 'A read state needs a signed-in user');
		}

		return $uid;

	}//end requireCaller()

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
			throw new NotAuthorizedException(message: 'This object cannot carry a read state');
		}

		return $uuid;

	}//end requireUuid()
}//end class

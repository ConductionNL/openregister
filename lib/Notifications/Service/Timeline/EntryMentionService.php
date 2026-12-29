<?php

/**
 * EntryMentionService: naming somebody in an entry pulls them in, and keeps
 * them in.
 *
 * Naming a colleague in a note is how work actually moves between desks. Today
 * it produces a notification and nothing else, so the colleague reads the note
 * once and never hears about the case again. Subscribing them is the same act
 * as watching, which is why this uses the watcher primitive rather than a
 * second subscription model (D-7).
 *
 * THE RULE THAT MATTERS: a mention cannot grant access. A principal who may not
 * read the object is neither notified nor subscribed, and not because the
 * notification would be empty — because naming somebody is otherwise a way to
 * tell them a case exists, who is on it and what it is called.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Timeline
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Timeline;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Interaction\AddressedObject;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\Notification\INotification;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Mentions in a timeline entry.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Timeline
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class EntryMentionService {

	/**
	 * The subject the notifier renders a mention under.
	 *
	 * @var string
	 */
	public const SUBJECT = 'timeline_mention';

	/**
	 * The token a mention is written as, in the shape nextcloud-vue writes it.
	 *
	 * Two forms, as `src/utils/mentions.js` serialises them: `@uid` when the
	 * uid holds only letters, digits, dot, dash, underscore and apostrophe,
	 * and `@"uid"` for anything else (a space or an `@`, both of which
	 * Nextcloud allows in a uid). Group 1 is the quoted uid, group 2 the bare
	 * one. The lookbehind keeps an e-mail address out: `info@conduction.nl`
	 * is not a mention of `conduction`.
	 *
	 * @var string
	 */
	private const MENTION_PATTERN = '/(?<![\p{L}\p{N}._@\'-])@(?:"([^"\r\n]{1,64})"|([\p{L}\p{N}][\p{L}\p{N}._\'-]{0,63}))/u';

	/**
	 * Constructor.
	 *
	 * @param MentionPrincipals $principals Resolves, identifies and subscribes the people named.
	 * @param MentionReadCheck  $readCheck  What the read check on a named principal uses.
	 * @param MentionDelivery   $delivery   Sends the notification and builds its link.
	 * @param LoggerInterface   $logger     Logger for the fail-closed paths.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly MentionPrincipals $principals,
		private readonly MentionReadCheck $readCheck,
		private readonly MentionDelivery $delivery,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The uids a text names.
	 *
	 * Resolution to a real principal happens here, so a sentence about
	 * "@home" produces nothing rather than a notification nobody receives.
	 *
	 * @param string|null $text The entry text.
	 *
	 * @return array<int,string> The uids named, each once, in the order written.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function parse(?string $text): array {
		if (is_string($text) === false || trim($text) === '') {
			return [];
		}

		$matches = [];
		if (preg_match_all(self::MENTION_PATTERN, $text, $matches) === false) {
			return [];
		}

		return $this->resolvedUids(matches: $matches);
	}//end parse()

	/**
	 * The real uids the matched tokens name, each once, in the order written.
	 *
	 * @param array<int,array<int,string>> $matches The `preg_match_all` result for MENTION_PATTERN.
	 *
	 * @return array<int,string> The uids named.
	 */
	private function resolvedUids(array $matches): array {
		$uids = [];
		foreach (array_keys($matches[0]) as $index) {
			$uid = $this->resolveToken(quoted: (string)$matches[1][$index], bare: (string)$matches[2][$index]);
			if ($uid === null || in_array($uid, $uids, true) === true) {
				continue;
			}

			$uids[] = $uid;
		}

		return $uids;
	}//end resolvedUids()

	/**
	 * The real uid one token names, or null.
	 *
	 * A bare token with an apostrophe is tried whole first (`@o'brien`), then
	 * up to the apostrophe, so a possessive (`@jurist's`) still names the
	 * person it named before the apostrophe was accepted.
	 *
	 * @param string $quoted The uid of the `@"uid"` form, or ''.
	 * @param string $bare   The uid of the `@uid` form, or ''.
	 *
	 * @return string|null The uid, or null when nobody real is named.
	 */
	private function resolveToken(string $quoted, string $bare): ?string {
		foreach ($this->tokenCandidates(quoted: $quoted, bare: $bare) as $candidate) {
			if ($candidate !== '' && $this->principals->userManager->userExists($candidate) === true) {
				return $candidate;
			}
		}

		return null;
	}//end resolveToken()

	/**
	 * The uids one token could name, most specific first.
	 *
	 * @param string $quoted The uid of the `@"uid"` form, or ''.
	 * @param string $bare   The uid of the `@uid` form, or ''.
	 *
	 * @return array<int,string> The quoted uid alone, or the bare uid and its part before an apostrophe.
	 */
	private function tokenCandidates(string $quoted, string $bare): array {
		if ($quoted !== '') {
			return [$quoted];
		}

		$candidates = [$bare];
		$apostrophe = strpos($bare, "'");
		if ($apostrophe !== false && $apostrophe > 0) {
			$candidates[] = substr($bare, 0, $apostrophe);
		}

		return $candidates;
	}//end tokenCandidates()

	/**
	 * Notify and subscribe everybody the entry named and who may read the object.
	 *
	 * Returns the uids that were actually pulled in, which is what the caller
	 * reports and what a test asserts on: a method that returned the uids it
	 * was ASKED about would pass whether the access check worked or not.
	 *
	 * @param WrittenEntry                                       $written   The entry just written: its object, uuid and text.
	 * @param array{register?: string|null, schema?: string|null} $addressed The register and schema as the caller addressed them.
	 *
	 * @return array<int,string> The uids notified and subscribed.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function apply(WrittenEntry $written, array $addressed = []): array {
		$author = $this->principals->userSession->getUser()?->getUID();
		$run    = new MentionRun(written: $written, register: ($addressed['register'] ?? null), schema: ($addressed['schema'] ?? null), author: $author);

		return $this->pullInNamed(run: $run);
	}//end apply()

	/**
	 * Notify and subscribe everybody the run's entry named, other than its author.
	 *
	 * @param MentionRun $run The entry, how it was addressed and who wrote it.
	 *
	 * @return array<int,string> The uids notified and subscribed.
	 */
	private function pullInNamed(MentionRun $run): array {
		$pulled = [];
		foreach ($this->parse(text: $run->written->message) as $uid) {
			// Naming yourself is not a mention. It notifies you of your
			// own sentence and subscribes you to a case you are on.
			if ($uid !== $run->author && $this->inAudience(run: $run, uid: $uid) === true && $this->pullIn(run: $run, uid: $uid) === true) {
				$this->notify(run: $run, uid: $uid);
				$pulled[] = $uid;
			}
		}

		return $pulled;
	}//end pullInNamed()

	/**
	 * Whether a named principal is in one of the groups the entry is for.
	 *
	 * An entry for named groups notifies and subscribes its members only;
	 * without the group manager nobody is (fails closed).
	 *
	 * @param MentionRun $run The entry.
	 * @param string     $uid The named principal.
	 *
	 * @return boolean True for an entry without groups, or a member of one of them.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function inAudience(MentionRun $run, string $uid): bool {
		$audience = $run->written->entry->audienceGroupList();
		if ($audience === []) {
			return true;
		}

		return $this->inAnyGroup(uid: $uid, groups: $audience);
	}//end inAudience()

	/**
	 * Whether the user is in one of the groups; false when group membership cannot be read.
	 *
	 * @param string             $uid    The user.
	 * @param array<int, string> $groups The group ids.
	 *
	 * @return bool
	 */
	private function inAnyGroup(string $uid, array $groups): bool {
		$manager = $this->principals->groups;
		if ($manager === null) {
			return false;
		}

		foreach ($groups as $group) {
			if ($manager->isInGroup($uid, $group) === true) {
				return true;
			}
		}

		return false;
	}//end inAnyGroup()

	/**
	 * Subscribe one named principal, when they may read the object.
	 *
	 * @param MentionRun $run The entry, how it was addressed and who wrote it.
	 * @param string     $uid The named principal.
	 *
	 * @return boolean True when they were subscribed.
	 */
	private function pullIn(MentionRun $run, string $uid): bool {
		$object = $run->written->object;
		if ($this->mayRead(object: $object, userId: $uid) === false) {
			return false;
		}

		return $this->subscribe(run: $run, uid: $uid);
	}//end pullIn()

	/**
	 * Subscribe a named user to the entry's object; a failure is logged and answers false.
	 *
	 * @param MentionRun $run The mention run.
	 * @param string     $uid The named user.
	 *
	 * @return bool Whether the user is subscribed.
	 */
	private function subscribe(MentionRun $run, string $uid): bool {
		$target = new AddressedObject(object: $run->written->object, register: $run->register, schema: $run->schema);
		try {
			$this->principals->watchers->subscribeMentioned(target: $target, userId: $uid);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[EntryMentionService] '.$uid.' was named in entry '.$run->written->uuid()
					.' but could not be subscribed',
				['exception' => $e]
			);
			return false;
		}

		return true;
	}//end subscribe()

	/**
	 * Whether a named principal may read the object at all.
	 *
	 * Fails CLOSED. A schema that cannot be resolved is a refusal, never an
	 * allow: the whole value of this check is that it is the thing standing
	 * between a mention and an object the mentioned principal cannot see.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $userId The named principal.
	 *
	 * @return boolean True when they may read it.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function mayRead(ObjectEntity $object, string $userId): bool {
		$schema = $this->schemaOf(object: $object);
		if ($schema === null) {
			return false;
		}

		return $this->readCheck->permissions->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: 'read'))
				->askedBy(userId: $userId, objectOwner: $object->getOwner())
				->about(object: $object, register: null)
		);
	}//end mayRead()

	/**
	 * The object's schema, read without RBAC; null (logged) when it cannot be resolved.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Schema|null
	 */
	private function schemaOf(ObjectEntity $object): ?Schema {
		try {
			return $this->readCheck->schemaMapper->find(id: (string)$object->getSchema(), _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[EntryMentionService] Schema for object '.(string)$object->getUuid()
					.' could not be resolved; refusing the mention',
				['exception' => $e]
			);
			return null;
		}
	}//end schemaOf()

	/**
	 * Tell the named principal they were named.
	 *
	 * A failure here is logged and swallowed. The subscription has already
	 * been written, and losing the whole entry because a notification backend
	 * was briefly unreachable would be a worse trade than a missing popup.
	 *
	 * @param MentionRun $run The entry, how it was addressed and who wrote it.
	 * @param string     $uid The named principal.
	 *
	 * @return void
	 */
	private function notify(MentionRun $run, string $uid): void {
		try {
			$this->delivery->notifications->notify($this->mentionNotification(run: $run, uid: $uid));
		} catch (Throwable $e) {
			$this->logger->warning(
				'[EntryMentionService] '.$uid.' was subscribed through entry '.$run->written->uuid()
					.' but could not be notified',
				['exception' => $e]
			);
		}
	}//end notify()

	/**
	 * The mention notification for one user, linked to the entry's object.
	 *
	 * @param MentionRun $run The mention run.
	 * @param string     $uid The user to notify.
	 *
	 * @return INotification
	 */
	private function mentionNotification(MentionRun $run, string $uid): INotification {
		$notification = $this->delivery->notifications->createNotification();
		$notification->setApp('openregister')
			->setUser($uid)
			->setDateTime(new DateTime())
			->setObject('timeline_entry', $run->written->uuid())
			->setSubject(self::SUBJECT, $this->mentionSubject(run: $run));
		$notification->setLink($this->objectLink(object: $run->written->object));

		return $notification;
	}//end mentionNotification()

	/**
	 * The subject parameters of a mention notification.
	 *
	 * @param MentionRun $run The mention run.
	 *
	 * @return array<string, mixed>
	 */
	private function mentionSubject(MentionRun $run): array {
		$object = $run->written->object;

		return [
			'objectUuid' => (string)$object->getUuid(),
			'objectTitle' => (string)($object->getName() ?? $object->getUuid()),
			'registerId' => $object->getRegister(),
			'schemaId' => $object->getSchema(),
			'entryUuid' => $run->written->uuid(),
			'author' => ($run->author ?? ''),
		];
	}//end mentionSubject()

	/**
	 * Where the notification takes the named principal: the object's page.
	 *
	 * The app that registered a deep link for the register and schema owns
	 * the page (a case in its case app), as in the other object notifications
	 * and the timeline search. Without one, Open Register's own object page.
	 *
	 * @param ObjectEntity $object The object the entry hangs on.
	 *
	 * @return string The absolute url.
	 */
	private function objectLink(ObjectEntity $object): string {
		$registerId = (int)$object->getRegister();
		$schemaId = (int)$object->getSchema();
		$uuid = (string)$object->getUuid();

		$url = $this->delivery->deepLinks->resolveUrl(
			registerId: $registerId,
			schemaId: $schemaId,
			objectData: ['uuid' => $uuid, 'id' => $uuid, 'register' => $registerId, 'schema' => $schemaId]
		);

		if ($url === null || $url === '') {
			$route = ['register' => $registerId, 'schema' => $schemaId, 'id' => $uuid];
			return $this->delivery->urls->linkToRouteAbsolute('openregister.ui.objectDetail', $route);
		}

		return $this->absoluteUrl(url: $url);
	}//end objectLink()

	/**
	 * A deep link as an absolute URL: a relative one is made absolute, an absolute one kept.
	 *
	 * @param string $url The deep link.
	 *
	 * @return string
	 */
	private function absoluteUrl(string $url): string {
		if (str_starts_with($url, 'http://') === false && str_starts_with($url, 'https://') === false) {
			return $this->delivery->urls->getAbsoluteURL($url);
		}

		return $url;
	}//end absoluteUrl()
}//end class

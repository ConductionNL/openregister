<?php

/**
 * Emergency self-granted access: taken with a reason, bounded, announced, audited.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;
use OCP\IUser;
use Throwable;

/**
 * Takes a break-glass grant on one record, and answers whether one holds.
 *
 * ONE EVALUATOR (design D-6). This class never decides access on its own: the
 * permission handler asks {@see grants()} as one more input after the deny pass,
 * so a deny still beats an emergency grant and nothing here reopens a record
 * the rules closed for another reason.
 *
 * THE GRANT IS A SEALED TRAIL ROW. {@see take()} writes one hash-chained audit
 * entry carrying the grantee, the verbs, the period and the reason; that row is
 * what {@see grants()} reads back. It is never written onto the record, so no
 * other reader's access moves, and it cannot be edited afterwards (design D-4).
 *
 * EVERY USE IS AUDITED AS MADE UNDER IT. Each time the grant is what admits a
 * request, a `break_glass.used` row names the grantee, the verb and the take it
 * relied on, once per verb per take per request.
 *
 * FAIL CLOSED. A trail that cannot be read holds no grant; a malformed
 * declaration offers none; an anonymous caller can take none.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */
class BreakGlassService {

	/**
	 * The trail action of a take.
	 *
	 * @var string
	 */
	public const TAKEN_ACTION = 'break_glass.taken';

	/**
	 * The trail action of a use.
	 *
	 * @var string
	 */
	public const USED_ACTION = 'break_glass.used';

	/**
	 * The notification subject of a take.
	 *
	 * @var string
	 */
	public const NOTIFICATION_SUBJECT = 'break_glass_taken';

	/**
	 * The app config key of the administered limit on one run of takes (ISO-8601 duration).
	 *
	 * @var string
	 */
	public const LIMIT_CONFIG_KEY = 'break_glass_run_limit';

	/**
	 * How many recent takes of one record are read back.
	 *
	 * @var integer
	 */
	private const TAKES_READ = 50;

	/**
	 * Uses already recorded in this request, keyed by record, grantee, verb and take.
	 *
	 * @var array<string, true>
	 */
	private array $recordedUses = [];

	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface $trail   The chained trail the takes and uses are sealed in.
	 * @param BreakGlassPeople          $people  Who is asking, their groups, and how the recipients are told.
	 * @param BreakGlassRuntime         $runtime The administered limit, the clock and the log.
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $trail,
		private readonly BreakGlassPeople $people,
		private readonly BreakGlassRuntime $runtime,
	) {
	}//end __construct()

	/**
	 * Take emergency access on one record, for the reason given.
	 *
	 * @param ObjectEntity $object The record.
	 * @param Schema       $schema Its schema, which must declare break glass.
	 * @param mixed        $reason Why; required.
	 *
	 * @return array<string, mixed> The grant: grantee, verbs, takenAt, until, chainStart, reason.
	 *
	 * @throws NotAuthorizedException When the schema declares none, the caller may not take it, or the run is at its limit.
	 * @throws InvalidArgumentException When no reason is given.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	public function take(ObjectEntity $object, Schema $schema, mixed $reason): array {
		$declaration = $this->declarationOffered(schema: $schema);
		$user        = $this->takingUser(declaration: $declaration, reason: $reason);

		$grantee = $user->getUID();
		$take    = (new BreakGlassPolicy(limitSeconds: $this->limitSeconds()))->take(
			declaration: $declaration,
			history: $this->historyOn(objectUuid: (string)$object->getUuid(), grantee: $grantee)
		);

		$context = $take->toContext(reason: trim($reason));
		$this->trail->createAuditTrailEntry(object: $object, action: self::TAKEN_ACTION, context: $context);
		$this->announce(declaration: $declaration, subject: $this->noticeSubject(object: $object, context: $context));

		return $context;
	}//end take()

	/**
	 * The schema's break-glass declaration, refused when it offers none.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return BreakGlassDeclaration The declaration.
	 *
	 * @throws NotAuthorizedException When the schema declares no emergency access.
	 */
	private function declarationOffered(Schema $schema): BreakGlassDeclaration {
		$declaration = BreakGlassDeclaration::fromSchema(schema: $schema);
		if ($declaration === null) {
			throw new NotAuthorizedException(
				message: 'Schema "' . ((string)($schema->getSlug() ?? $schema->getId())) . '" does not offer emergency access'
			);
		}

		return $declaration;
	}//end declarationOffered()

	/**
	 * The signed-in user taking emergency access, refused without a reason or the right groups.
	 *
	 * @param BreakGlassDeclaration $declaration The schema's declaration.
	 * @param mixed                 $reason      Why; required.
	 *
	 * @return IUser The user.
	 *
	 * @throws NotAuthorizedException When nobody is signed in or the caller may not take it.
	 * @throws InvalidArgumentException When no reason is given.
	 */
	private function takingUser(BreakGlassDeclaration $declaration, mixed $reason): IUser {
		$user = $this->people->userSession->getUser();
		if ($user === null) {
			throw new NotAuthorizedException(message: 'Emergency access is taken by a signed-in user');
		}

		if (is_string($reason) === false || trim($reason) === '') {
			throw new InvalidArgumentException('A reason is required to take emergency access');
		}

		if ($declaration->mayBeTakenBy(callerGroups: $this->people->groupManager->getUserGroupIds($user)) === false) {
			throw new NotAuthorizedException(message: 'You may not take emergency access on this schema');
		}

		return $user;
	}//end takingUser()

	/**
	 * Whether a break-glass grant admits this user to this verb on this record now.
	 *
	 * Records the use on the chained trail when it does (task 4.5).
	 *
	 * @param string|null  $userId The caller.
	 * @param ObjectEntity $object The record.
	 * @param Schema|null  $schema Its schema.
	 * @param string       $verb   The verb asked for.
	 *
	 * @return bool True only when the schema declares the verb and a take of this user holds now.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	public function grants(?string $userId, ObjectEntity $object, ?Schema $schema, string $verb): bool {
		$ask = new BreakGlassAsk(userId: $userId, object: $object, schema: $schema, verb: $verb);
		if ($this->mayAskFor(ask: $ask) === false) {
			return false;
		}

		$current = $this->runningTake(ask: $ask);
		if ($current === null) {
			return false;
		}

		$this->recordUse(ask: $ask, take: $current);

		return true;
	}//end grants()

	/**
	 * Whether a signed-in caller asks for a verb the schema's declaration grants NOW.
	 *
	 * The declaration as it stands now bounds the grant: narrowing or removing
	 * it takes effect on every take still running.
	 *
	 * @param BreakGlassAsk $ask The caller, the record's schema and the verb asked for.
	 *
	 * @return bool True when the verb may be granted by break glass at all.
	 */
	private function mayAskFor(BreakGlassAsk $ask): bool {
		if ($this->refusedAsk(userId: $ask->userId, verb: $ask->verb) === true) {
			return false;
		}

		$declaration = BreakGlassDeclaration::fromSchema(schema: $ask->schema);

		return $declaration !== null && $declaration->grants(verb: $ask->verb) === true;
	}//end mayAskFor()

	/**
	 * Whether the ask is refused outright: nobody signed in, or a verb break glass never grants.
	 *
	 * @param string|null $userId The caller.
	 * @param string      $verb   The verb asked for.
	 *
	 * @return bool True when refused.
	 */
	private function refusedAsk(?string $userId, string $verb): bool {
		return $userId === null || $userId === '' || in_array($verb, BreakGlassDeclaration::REFUSED_VERBS, true) === true;
	}//end refusedAsk()

	/**
	 * The grantee's take on the record that holds the verb now, if any.
	 *
	 * @param BreakGlassAsk $ask The record, the caller (the grantee) and the verb asked for.
	 *
	 * @return BreakGlassTake|null The running take; none for a record without a UUID.
	 */
	private function runningTake(BreakGlassAsk $ask): ?BreakGlassTake {
		$uuid = (string)$ask->object->getUuid();
		if ($uuid === '') {
			return null;
		}

		$history = $this->historyOn(objectUuid: $uuid, grantee: (string)$ask->userId);
		$current = (new BreakGlassPolicy())->currentRun(history: $history);
		if ($current === null || $current->grantsAt(verb: $ask->verb, now: $history->now) === false) {
			return null;
		}

		return $current;
	}//end runningTake()

	/**
	 * A grantee's takes on one record, as of now.
	 *
	 * @param string $objectUuid The record.
	 * @param string $grantee    Who takes, or uses, the emergency access.
	 *
	 * @return BreakGlassHistory The grantee, the takes on the record and the current time.
	 */
	private function historyOn(string $objectUuid, string $grantee): BreakGlassHistory {
		return new BreakGlassHistory(grantee: $grantee, priorTakes: $this->takesOn(objectUuid: $objectUuid), now: $this->runtime->clock->getTime());
	}//end historyOn()

	/**
	 * The takes recorded on one record, newest first; none when the trail cannot be read.
	 *
	 * @param string $objectUuid The record.
	 *
	 * @return array<int, BreakGlassTake> The takes.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	public function takesOn(string $objectUuid): array {
		try {
			$rows = $this->trail->findObjectActions(
				objectUuid: $objectUuid,
				options: new ActionLookupOptions(actions: [self::TAKEN_ACTION], limit: self::TAKES_READ)
			);
		} catch (Throwable $e) {
			// Fail CLOSED: a take that cannot be read admits nobody.
			$this->runtime->logger->warning(
				message: '[BreakGlassService] Could not read the emergency takes; none holds',
				context: ['file' => __FILE__, 'line' => __LINE__, 'objectUuid' => $objectUuid, 'error' => $e->getMessage()]
			);
			return [];
		}

		$takes = [];
		foreach ($rows as $row) {
			$take = $this->takeOf(row: $row);
			if ($take !== null) {
				$takes[] = $take;
			}
		}

		return $takes;
	}//end takesOn()

	/**
	 * The take one trail row holds, only when the row's actor is its grantee.
	 *
	 * The actor check means a row naming somebody else as grantee, however it
	 * got there, grants that somebody nothing.
	 *
	 * @param mixed $row One trail row.
	 *
	 * @return BreakGlassTake|null The take.
	 */
	private function takeOf(mixed $row): ?BreakGlassTake {
		if (($row instanceof AuditRecordInterface) === false || $row->getAction() !== self::TAKEN_ACTION) {
			return null;
		}

		return $this->ownTake(row: $row);
	}//end takeOf()

	/**
	 * The take a TAKEN row holds, only when the row's actor is its grantee.
	 *
	 * @param AuditRecordInterface $row One TAKEN trail row.
	 *
	 * @return BreakGlassTake|null The take.
	 */
	private function ownTake(AuditRecordInterface $row): ?BreakGlassTake {
		$take = BreakGlassTake::fromContext(context: $row->getChanged());
		if ($take === null || $take->grantee !== $row->getUser()) {
			return null;
		}

		return $take;
	}//end ownTake()

	/**
	 * Record a use of the grant on the chained trail, once per verb per take per request.
	 *
	 * @param BreakGlassAsk  $ask  The record and the verb used.
	 * @param BreakGlassTake $take The take relied on.
	 *
	 * @return void
	 */
	private function recordUse(BreakGlassAsk $ask, BreakGlassTake $take): void {
		$key = $ask->object->getUuid() . '|' . $take->grantee . '|' . $ask->verb . '|' . $take->takenAt;
		if (isset($this->recordedUses[$key]) === true) {
			return;
		}

		$this->recordedUses[$key] = true;
		$this->trail->createAuditTrailEntry(
			object: $ask->object,
			action: self::USED_ACTION,
			context: [
				'grantee' => $take->grantee,
				'verb' => $ask->verb,
				'takenAt' => BreakGlassTake::moment(timestamp: $take->takenAt),
				'until' => BreakGlassTake::moment(timestamp: $take->until),
			],
			actorId: $take->grantee
		);
	}//end recordUse()

	/**
	 * The administered limit on one run, in seconds; null when none is administered or it is malformed.
	 *
	 * @return int|null The limit.
	 */
	private function limitSeconds(): ?int {
		try {
			$configured = $this->runtime->appConfig->getValueString(AppIdentity::APP_ID, self::LIMIT_CONFIG_KEY, '');
		} catch (Throwable $e) {
			return null;
		}

		return BreakGlassDeclaration::durationSecondsOf(value: $configured);
	}//end limitSeconds()

	/**
	 * Tell every declared recipient at this moment.
	 *
	 * A recipient who cannot be told is logged, not fatal: the take is already
	 * sealed on the trail, and refusing the help at the counter because a
	 * notification failed would punish the person being helped.
	 *
	 * @param BreakGlassDeclaration $declaration The declaration naming the recipients.
	 * @param array<string, mixed>  $subject     The notice's subject parameters ({@see noticeSubject()}).
	 *
	 * @return void
	 */
	private function announce(BreakGlassDeclaration $declaration, array $subject): void {
		foreach ($this->recipients(declaration: $declaration, grantee: (string)$subject['grantee']) as $recipient) {
			try {
				$notification = $this->people->notifications->createNotification();
				$notification->setApp(AppIdentity::APP_ID);
				$notification->setUser($recipient);
				$notification->setDateTime(new DateTime('@' . $this->runtime->clock->getTime()));
				$notification->setObject('object', $subject['objectUuid']);
				$notification->setSubject(self::NOTIFICATION_SUBJECT, $subject);
				$this->people->notifications->notify($notification);
			} catch (Throwable $e) {
				$this->runtime->logger->warning(
					message: '[BreakGlassService] Could not tell a recipient about emergency access',
					context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $subject['objectUuid'], 'error' => $e->getMessage()]
				);
			}//end try
		}//end foreach
	}//end announce()

	/**
	 * The subject parameters of the notice a take sends: the record and the take.
	 *
	 * @param ObjectEntity         $object  The record.
	 * @param array<string, mixed> $context The take.
	 *
	 * @return array{objectTitle: string, objectUuid: string, grantee: mixed, verbs: string, until: mixed, reason: mixed} The parameters.
	 */
	private function noticeSubject(ObjectEntity $object, array $context): array {
		return [
			'objectTitle' => ($object->getName() ?? (string)$object->getUuid()),
			'objectUuid' => (string)$object->getUuid(),
			'grantee' => $context['grantee'],
			'verbs' => implode(', ', $context['verbs']),
			'until' => $context['until'],
			'reason' => $context['reason'],
		];
	}//end noticeSubject()

	/**
	 * The declared users and the members of the declared groups, each once.
	 *
	 * The grantee is told too when declared: the notice is the record that the
	 * grant was taken, and somebody taking it on their own team is still news.
	 *
	 * @param BreakGlassDeclaration $declaration The declaration.
	 * @param string                $grantee     Who took it.
	 *
	 * @return array<int, string> The recipients' uids.
	 */
	private function recipients(BreakGlassDeclaration $declaration, string $grantee): array {
		$recipients = $declaration->notifyUsers;
		foreach ($declaration->notifyGroups as $groupId) {
			$group = $this->people->groupManager->get($groupId);
			if ($group === null) {
				$this->runtime->logger->warning(
					message: '[BreakGlassService] A declared recipient group does not exist',
					context: ['file' => __FILE__, 'line' => __LINE__, 'group' => $groupId, 'grantee' => $grantee]
				);
				continue;
			}

			foreach ($group->getUsers() as $member) {
				$recipients[] = $member->getUID();
			}
		}

		return array_values(array_unique($recipients));
	}//end recipients()
}//end class

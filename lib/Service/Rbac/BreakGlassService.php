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

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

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

	use BreakGlassTakeReads;
	use BreakGlassTakeSteps;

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
	 * Refuses with NotAuthorizedException when the schema declares none, the caller may not take it or
	 * the run is at its limit, and with InvalidArgumentException when no reason is given.
	 *
	 * @param ObjectEntity $object The record.
	 * @param Schema       $schema Its schema, which must declare break glass.
	 * @param mixed        $reason Why; required.
	 *
	 * @return array<string, mixed> The grant: grantee, verbs, takenAt, until, chainStart, reason.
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

}//end class

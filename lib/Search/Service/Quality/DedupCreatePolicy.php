<?php

/**
 * OpenRegister DedupCreatePolicy
 *
 * Enforces the create-time half of `x-openregister-dedup`: `onCreate`
 * (`warn` by default, or `block`) and `overrideGroups`. The endpoint in
 * {@see \OCA\OpenRegister\Search\Controller\DuplicateController::check()} answers the
 * question; this enforces the answer on the save path, so a client that never
 * asks is still stopped.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Quality;

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\DuplicateBlockedException;
use OCA\OpenRegister\Kernel\Contracts\CreateCandidate;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The declared create-time duplicate policy, enforced server-side.
 *
 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-schema-declares-what-a-strong-match-does-at-create
 */
class DedupCreatePolicy implements DedupCreatePolicyInterface {

	/**
	 * The policy a schema gets when it declares none.
	 *
	 * @var string
	 */
	private const DEFAULT_ON_CREATE = 'warn';

	/**
	 * The policy that refuses.
	 *
	 * @var string
	 */
	private const BLOCK = 'block';

	/**
	 * Wire collaborators.
	 *
	 * @param DuplicateDetectionServiceInterface $duplicates The one scorer, reused rather than reimplemented.
	 * @param IUserSession $userSession Current session, to name the caller.
	 * @param IGroupManager $groupManager Group membership, to evaluate `overrideGroups`.
	 * @param DedupOverrideAudit $audit Audit writer for the override record, and the logger for its failure.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DuplicateDetectionServiceInterface $duplicates,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly DedupOverrideAudit $audit,
	) {
	}//end __construct()

	/**
	 * Enforce `onCreate` for one create.
	 *
	 * Returns the matches an override was exercised over, so the caller can
	 * put them on the audit trail of the object it goes on to write, and an
	 * empty array in every other case. Throws when the create is refused.
	 *
	 * A match returned by {@see DuplicateDetectionService::checkCandidate()}
	 * is ALREADY at or above the schema's threshold — the scorer drops
	 * everything below it — so "there is a match" and "there is a strong
	 * match" are the same statement here, and re-testing the score against
	 * the threshold a second time would only invite the two to drift.
	 *
	 * @param CreateCandidate $candidate The register and schema, the body (override flag already removed),
	 *                                   and whether the caller asked to save anyway.
	 *
	 * @return array<int, array<string, mixed>> Matches overridden, for the audit entry; empty otherwise.
	 *
	 * @throws DuplicateBlockedException When the schema blocks and the caller may not override.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-schema-declares-what-a-strong-match-does-at-create
	 */
	#[\Override]
	public function guardCreate(CreateCandidate $candidate): array {
		$annotation = $this->duplicates->dedupAnnotation(register: $candidate->register, schema: $candidate->schema);
		if ((string)($annotation['onCreate'] ?? self::DEFAULT_ON_CREATE) !== self::BLOCK) {
			return [];
		}

		$matches = $this->duplicates->checkCandidate(
			request: new DedupRun(register: $candidate->register, schema: $candidate->schema),
			candidate: $candidate->data
		);
		$overridden = count($matches) > 0 && $candidate->overrideRequested === true && $this->mayOverride(annotation: $annotation);
		return $this->admitted(matches: $matches, overridden: $overridden);
	}//end guardCreate()

	/**
	 * What a blocking schema lets through: nothing to report without matches, the matches when
	 * an allowed override was requested, and a refusal otherwise.
	 *
	 * @param array<int, array<string, mixed>> $matches    The stored objects the body matches.
	 * @param bool                             $overridden Whether an allowed override was requested.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws DuplicateBlockedException When there are matches and no allowed override.
	 */
	private function admitted(array $matches, bool $overridden): array {
		if (count($matches) === 0) {
			return [];
		}

		if ($overridden === true) {
			return $matches;
		}

		throw new DuplicateBlockedException(
			message: sprintf(
				'This object matches %s existing object(s) on the schema\'s duplicate rules and cannot be created.',
				count($matches)
			),
			matches: $matches
		);
	}//end guardCreate()

	/**
	 * Record on the created object that a blocking match was overridden.
	 *
	 * Best-effort: the object is already written, and losing the audit row
	 * must not undo a save that succeeded. It is logged at warning level
	 * instead, because an override that left no trace is the thing an
	 * administrator would want to know about.
	 *
	 * The audit trail records rows of the stored entity, so an object of any
	 * other shape leaves no audit row (the save path always passes one).
	 *
	 * @param ObjectEntityInterface $object The object that was created anyway.
	 * @param array<int, array<string, mixed>> $matches The matches it was created over.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-schema-declares-what-a-strong-match-does-at-create
	 */
	#[\Override]
	public function recordOverride(ObjectEntityInterface $object, array $matches): void {
		if (count($matches) === 0 || $object instanceof ObjectEntity === false) {
			return;
		}

		try {
			$this->audit->auditTrailMapper->recordObjectEvent(event: self::overrideEvent(object: $object, matches: $matches));
		} catch (Throwable $e) {
			$this->audit->logger->warning(
				'[DedupCreatePolicy] duplicate override could not be audited: ' . $e->getMessage(),
				['objectUuid' => (string)$object->getUuid(), 'matchedObjects' => self::matchedUuids(matches: $matches)]
			);
		}
	}//end recordOverride()

	/**
	 * The audit event of a create that went ahead over strong matches.
	 *
	 * @param ObjectEntity                     $object  The object that was created anyway.
	 * @param array<int, array<string, mixed>> $matches The matches it was created over.
	 *
	 * @return ObjectAuditEvent The event, naming the matched uuids and the matches.
	 */
	private static function overrideEvent(ObjectEntity $object, array $matches): ObjectAuditEvent {
		return new ObjectAuditEvent(
			object: $object,
			action: self::OVERRIDE_ACTION,
			context: [
				'matchedObjects' => self::matchedUuids(matches: $matches),
				'matches' => $matches,
			]
		);
	}//end overrideEvent()

	/**
	 * The uuids of the matches, in order, without the ones that have none.
	 *
	 * @param array<int, array<string, mixed>> $matches The matches.
	 *
	 * @return list<string>
	 */
	private static function matchedUuids(array $matches): array {
		$uuids = [];
		foreach ($matches as $match) {
			$uuid = (string)($match['uuid'] ?? '');
			if ($uuid !== '') {
				$uuids[] = $uuid;
			}
		}

		return $uuids;
	}//end matchedUuids()

	/**
	 * Whether the calling user is in one of the declared override groups.
	 *
	 * There is deliberately NO implicit administrator bypass. ADR-023 wants
	 * the permission declared, and a schema that blocks without naming an
	 * override group has said that nobody overrides — which is a legitimate
	 * thing to declare, and would be silently untrue if admin passed anyway.
	 *
	 * @param array<string, mixed> $annotation The `x-openregister-dedup` block.
	 *
	 * @return bool True when the caller may save through a blocking match.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-schema-declares-what-a-strong-match-does-at-create
	 */
	private function mayOverride(array $annotation): bool {
		$groups = ($annotation['overrideGroups'] ?? null);
		if (is_array($groups) === false || count($groups) === 0) {
			return false;
		}

		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		return $this->isInAnyGroup(uid: $user->getUID(), groups: $groups);
	}//end mayOverride()

	/**
	 * Whether a user is in one of the named groups; a blank or non-string entry names none.
	 *
	 * @param string       $uid    The user.
	 * @param array<mixed> $groups The declared override groups.
	 *
	 * @return bool True when the user is in at least one of them.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-schema-declares-what-a-strong-match-does-at-create
	 */
	private function isInAnyGroup(string $uid, array $groups): bool {
		foreach ($groups as $group) {
			if (is_string($group) === false || $group === '') {
				continue;
			}

			if ($this->groupManager->isInGroup($uid, $group) === true) {
				return true;
			}
		}

		return false;
	}//end isInAnyGroup()
}//end class

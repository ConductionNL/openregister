<?php

/**
 * DraftTrailRedaction — a removed draft's earlier audit values go with it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\AuditTrail\AuditDiffStoreInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Audit\AuditResealInterface;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Redacts every value a removed draft left in the audit trail.
 *
 * A draft is removed for good and no tombstone of unsent input is kept, but
 * its saves wrote create and update entries holding what was typed. This
 * takes those values out through the archival anonymisation primitive: every
 * property of every stored diff of the draft is replaced by the redaction
 * marker, one `archival.anonymise` entry records the act and the chain is
 * re-sealed (openregister#4708). Property names, moments and actors stay.
 *
 * Run before the `draft.removed` entry is written, so that entry's own facts
 * are not redacted with the rest. A failure never brings the draft back: it is
 * logged without any value and the removal goes on.
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#requirement-a-removed-draft-leaves-no-values-in-the-audit-trail
 */
class DraftTrailRedaction {

	/**
	 * The profile and decision the act entry names.
	 *
	 * @var string
	 */
	public const PROFILE = 'draft.removed';

	/**
	 * Constructor.
	 *
	 * @param AuditDiffStoreInterface $store       The draft's stored diffs.
	 * @param AuditResealInterface    $chain       The hash chain.
	 * @param LoggerInterface         $logger      Logger.
	 * @param IUserSession|null       $userSession Who removes the draft, when a user does.
	 */
	public function __construct(
		private readonly AuditDiffStoreInterface $store,
		private readonly AuditResealInterface $chain,
		private readonly LoggerInterface $logger,
		private readonly ?IUserSession $userSession = null,
	) {

	}//end __construct()

	/**
	 * Redact the removed draft's values from its audit entries.
	 *
	 * @param ObjectEntity $draft The draft, read before it was removed.
	 * @param string|null  $job   The job removing it, or null when a user (or nobody) does.
	 *
	 * @return bool True when the trail holds none of its values any more (also when it held none).
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#requirement-a-removed-draft-leaves-no-values-in-the-audit-trail
	 */
	public function redact(ObjectEntity $draft, ?string $job = null): bool {
		$uuid = (string)($draft->getUuid() ?? '');
		if ($uuid === '') {
			return true;
		}

		try {
			$properties = $this->propertiesIn(diffs: $this->store->diffsOfObject(objectUuid: $uuid));
			if ($properties === []) {
				return true;
			}

			$before = (array)$draft->getObject();
			$plan = new AnonymisationPlan(
				objectUuid: $uuid,
				profileName: self::PROFILE,
				payload: new AnonymisedPayload(before: $before, after: [], changedProperties: $properties, keptProperties: []),
				saltFingerprint: ''
			);
			$draftId = $draft->getId();
			if ($draftId !== null) {
				$draftId = (int)$draftId;
			}

			$target = new AuditTrailAnonymisationTarget(
				store: $this->store,
				chain: $this->chain,
				authority: $this->authority(job: $job),
				objectId: $draftId
			);
			$target->prepare(plan: $plan);
			$target->apply(plan: $plan);

			return true;
		} catch (Throwable $e) {
			// Identifiers only: the values are what is being removed.
			$this->logger->error(
				message: '[DraftTrailRedaction] A draft was removed and its audit values could not be redacted',
				context: ['uuid' => $uuid, 'error' => $e::class]
			);

			return false;
		}//end try

	}//end redact()

	/**
	 * Every property name any stored diff of the draft carries.
	 *
	 * The diffs, not the draft's last payload: a value typed and then cleared
	 * is still in an earlier entry, under a property the payload may no longer
	 * have.
	 *
	 * @param array<int, array<string, mixed>> $diffs The stored diffs by row id.
	 *
	 * @return list<string>
	 */
	private function propertiesIn(array $diffs): array {
		$properties = [];
		foreach ($diffs as $diff) {
			foreach (array_keys($diff) as $property) {
				$properties[(string)$property] = true;
			}
		}

		return array_keys($properties);

	}//end propertiesIn()

	/**
	 * Who runs the act: the removing job, else the signed-in user, else the system.
	 *
	 * @param string|null $job The removing job.
	 *
	 * @return AnonymisationAuthority
	 */
	private function authority(?string $job): AnonymisationAuthority {
		if ($job !== null) {
			return new AnonymisationAuthority(actorId: 'job:' . $job, actorName: $job, decision: self::PROFILE);
		}

		$user = $this->userSession?->getUser();
		if ($user !== null) {
			return new AnonymisationAuthority(actorId: $user->getUID(), actorName: $user->getDisplayName(), decision: self::PROFILE);
		}

		return new AnonymisationAuthority(actorId: 'system', actorName: 'System', decision: self::PROFILE);

	}//end authority()
}//end class

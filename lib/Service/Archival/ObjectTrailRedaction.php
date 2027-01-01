<?php

/**
 * ObjectTrailRedaction — values an object no longer holds leave its audit trail too.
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

/**
 * Redacts an object's earlier audit values through the archival anonymisation
 * primitive, keeping a named set of properties.
 *
 * Every property of every stored diff of the object is replaced by the
 * redaction marker, except the kept ones; one `archival.anonymise` entry
 * records the act and the hash chain is re-sealed from the first rewritten
 * entry, so `verifyChain()` stays valid. Property names, moments and actors
 * stay. Used for a removed draft (nothing kept) and for an object that expiry
 * anonymises (the schema's `keep` list kept).
 *
 * @spec openspec/specs/expired-object-sweep/spec.md#requirement-anonymisation-takes-the-removed-values-out-of-the-audit-trail-req-exp-004
 */
class ObjectTrailRedaction {

	/**
	 * Constructor.
	 *
	 * @param AuditDiffStoreInterface $store       The object's stored diffs.
	 * @param AuditResealInterface    $chain       The hash chain.
	 * @param LoggerInterface         $logger      Logger.
	 * @param IUserSession|null       $userSession Who acts, when a user does.
	 */
	public function __construct(
		protected readonly AuditDiffStoreInterface $store,
		protected readonly AuditResealInterface $chain,
		protected readonly LoggerInterface $logger,
		protected readonly ?IUserSession $userSession = null,
	) {

	}//end __construct()

	/**
	 * Redact every audit value of the object outside the kept properties.
	 *
	 * @param ObjectEntity          $object    The object, read before its values were removed.
	 * @param TrailRedactionRequest $redaction The profile, kept properties, remaining data and acting job.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When a removed value would survive the redaction; nothing is rewritten then.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md#requirement-anonymisation-takes-the-removed-values-out-of-the-audit-trail-req-exp-004
	 */
	public function redactTrail(ObjectEntity $object, TrailRedactionRequest $redaction): void {
		$payload = $this->payloadOf(object: $object, redaction: $redaction);
		if ($payload === null) {
			return;
		}

		$plan   = new AnonymisationPlan(
			objectUuid: (string)$object->getUuid(),
			profileName: $redaction->profile,
			payload: $payload,
			saltFingerprint: ''
		);
		$target = $this->targetFor(object: $object, redaction: $redaction);
		$target->prepare(plan: $plan);
		$target->apply(plan: $plan);

	}//end redactTrail()

	/**
	 * The anonymised payload of the object's trail, null when nothing outside the kept properties is in it.
	 *
	 * @param ObjectEntity          $object    The object, read before its values were removed.
	 * @param TrailRedactionRequest $redaction The kept properties and the remaining data.
	 *
	 * @return AnonymisedPayload|null
	 */
	private function payloadOf(ObjectEntity $object, TrailRedactionRequest $redaction): ?AnonymisedPayload {
		$properties = $this->removedProperties(object: $object, keep: $redaction->keep);
		if ($properties === []) {
			return null;
		}

		return new AnonymisedPayload(
			before: (array)$object->getObject(),
			after: $redaction->after,
			changedProperties: $properties,
			keptProperties: array_values($redaction->keep)
		);

	}//end payloadOf()

	/**
	 * The properties of the object's stored diffs that are not kept; none for an object without a uuid.
	 *
	 * @param ObjectEntity       $object The object.
	 * @param array<int, string> $keep   The kept properties.
	 *
	 * @return array<int, string>
	 */
	private function removedProperties(ObjectEntity $object, array $keep): array {
		$uuid = (string)($object->getUuid() ?? '');
		if ($uuid === '') {
			return [];
		}

		return array_values(array_diff($this->propertiesIn(diffs: $this->store->diffsOfObject(objectUuid: $uuid)), $keep));

	}//end removedProperties()

	/**
	 * The audit trail target the anonymisation is applied to.
	 *
	 * @param ObjectEntity          $object    The object.
	 * @param TrailRedactionRequest $redaction The profile and acting job.
	 *
	 * @return AuditTrailAnonymisationTarget
	 */
	private function targetFor(ObjectEntity $object, TrailRedactionRequest $redaction): AuditTrailAnonymisationTarget {
		$objectId = $object->getId();
		if ($objectId !== null) {
			$objectId = (int)$objectId;
		}

		return new AuditTrailAnonymisationTarget(
			store: $this->store,
			chain: $this->chain,
			authority: $this->authority(job: $redaction->job, decision: $redaction->profile),
			objectId: $objectId
		);

	}//end targetFor()

	/**
	 * The properties named in any of the object's stored diffs.
	 *
	 * @param array<int, array<string, mixed>> $diffs The diffs by audit id.
	 *
	 * @return array<int, string>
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
	 * Who the act entry names: the job, else the user, else the system.
	 *
	 * @param string|null $job      The job acting, if any.
	 * @param string      $decision The decision the entry records.
	 *
	 * @return AnonymisationAuthority
	 */
	private function authority(?string $job, string $decision): AnonymisationAuthority {
		if ($job !== null) {
			return new AnonymisationAuthority(actorId: 'job:' . $job, actorName: $job, decision: $decision);
		}

		$user = $this->userSession?->getUser();
		if ($user !== null) {
			return new AnonymisationAuthority(actorId: $user->getUID(), actorName: $user->getDisplayName(), decision: $decision);
		}

		return new AnonymisationAuthority(actorId: 'system', actorName: 'System', decision: $decision);

	}//end authority()
}//end class

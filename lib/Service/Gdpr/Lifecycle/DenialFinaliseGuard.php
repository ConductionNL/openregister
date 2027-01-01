<?php

/**
 * OpenRegister DenialFinaliseGuard
 *
 * Lifecycle-transition guard the `dsar-case-subsystem` head's `finaliseDenial`
 * transition references via its `requires` binding (ADR-031 §3). The declarative
 * head owns the lifecycle graph; this class authors the single imperative PHP
 * seam the graph reaches for — a precondition check, not business logic smuggled
 * out of the schema.
 *
 * Contract:
 *   - refuse `finaliseDenial` when the case's `regulatorReference` is empty;
 *   - refuse `finaliseDenial` when the caller is not identified — finalising a
 *     denial is a reportable regulatory act and MUST be attributable to a uid;
 *   - permit `finaliseDenial` only when both an identified caller and a
 *     `regulatorReference` are present;
 *   - never gate `draftDenial` (drafting a `denialGround` stays possible without
 *     a regulator reference);
 *   - fail closed — anything other than an identified caller plus a
 *     confirmed-present reference on the `finaliseDenial` action denies the
 *     transition.
 *
 * The guard is read-only (it never mutates the object); the head's declarative
 * lifecycle performs the state change once the guard allows it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr\Lifecycle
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

namespace OCA\OpenRegister\Service\Gdpr\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;

/**
 * Refuses `finaliseDenial` unless a `regulatorReference` is present.
 */
final class DenialFinaliseGuard implements LifecycleGuardInterface {

	/**
	 * The transition action this guard gates.
	 *
	 * @var string
	 */
	public const ACTION_FINALISE_DENIAL = 'finaliseDenial';

	/**
	 * The case property that must be present before finalising a denial.
	 *
	 * @var string
	 */
	public const FIELD_REGULATOR_REFERENCE = 'regulatorReference';

	/**
	 * Authorise (or deny) a transition.
	 *
	 * Only `finaliseDenial` is gated. Any other action (including
	 * `draftDenial`) is allowed by this guard — it exists solely to enforce the
	 * finalise-time preconditions. The check fails closed: it allows finalise
	 * ONLY when it can positively confirm an identified caller AND a non-empty
	 * `regulatorReference`; every other outcome denies.
	 *
	 * @param array<string, mixed> $object The loaded case payload at its current state.
	 * @param string $action The transition action being applied.
	 * @param string $userId The uid of the caller ('' when no session user).
	 *
	 * @return GuardResult Allow or deny + optional deny message.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) GuardResult::allow()/deny() are the sanctioned value-object factories.
	 *
	 * @spec openspec/specs/dsar-denial-guard/spec.md
	 */
	#[\Override]
	public function check(array $object, string $action, string $userId): GuardResult {
		// The gate applies ONLY at finalise. draftDenial (and any other
		// action) is never blocked by this guard — drafting a denialGround
		// must remain possible without a regulatorReference.
		if ($action !== self::ACTION_FINALISE_DENIAL) {
			return GuardResult::allow();
		}

		return $this->finaliseVerdict(object: $object, userId: $userId);
	}//end check()

	/**
	 * The verdict on finalising a denial: an identified caller and a regulator reference.
	 *
	 * @param array<string, mixed> $object The loaded case payload at its current state.
	 * @param string               $userId The uid of the caller ('' when no session user).
	 *
	 * @return GuardResult Allow, or deny with the missing precondition named.
	 *
	 * @spec openspec/specs/dsar-denial-guard/spec.md
	 */
	private function finaliseVerdict(array $object, string $userId): GuardResult {
		// Fail closed on an UNIDENTIFIED caller. LifecycleValidationListener
		// resolves the uid as `$this->userSession->getUser()?->getUID() ?? ''`,
		// so the empty string IS the "no session user" signal — it is not a
		// uid this guard may treat as a handler. Finalising a denial is the
		// act that moves a data-subject request into the `refused` final state
		// and is reportable to the regulator; it must be attributable to a
		// person, so an unattributable attempt is denied rather than allowed.
		if (trim($userId) === '') {
			return GuardResult::deny(
				message: 'A denial can only be finalised by an identified user.'
			);
		}

		// Fail closed: only a value that is present, a string, and non-empty
		// after trimming counts as a satisfied precondition. A missing key,
		// a null, a non-string, or a whitespace-only value all deny.
		$reference = ($object[self::FIELD_REGULATOR_REFERENCE] ?? null);
		if (is_string($reference) === true && trim($reference) !== '') {
			return GuardResult::allow();
		}

		return GuardResult::deny(
			message: 'A regulatorReference is required before a denial can be finalised.'
		);

	}//end finaliseVerdict()
}//end class

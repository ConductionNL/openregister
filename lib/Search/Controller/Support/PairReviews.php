<?php

/**
 * OpenRegister pair reviews
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use OCA\OpenRegister\Search\Service\Quality\PairDismissal;
use OCA\OpenRegister\Search\Service\Quality\ReviewedPair;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use Throwable;

/**
 * Recording and undoing the review of a duplicate-candidate pair.
 *
 * Gated by the schema's declared `dismissGroups` (ADR-023).
 *
 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-reviewed-pair-is-recorded-as-not-a-duplicate-and-stops-being-offered-req-dmd-003
 */
final class PairReviews {
	/**
	 * Bundle the request and the duplicate-detection services.
	 *
	 * @param IRequest                    $request  The current request.
	 * @param DuplicateControllerServices $services The duplicate-detection API services.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly DuplicateControllerServices $services,
	) {
	}//end __construct()

	/**
	 * Record that two objects were reviewed and are NOT the same, so the
	 * scorer stops offering the pair.
	 *
	 * Gated by the schema's declared `dismissGroups`. ADR-023: the permission
	 * to say "these are different people" is a declaration on the schema, not
	 * an `isAdmin()` in a controller, because who is competent to make that
	 * judgement differs per register — a party registry and a permit register
	 * do not have the same reviewers.
	 *
	 * @param string $register Register reference.
	 * @param string $schema Schema reference.
	 *
	 * @return JSONResponse The stored dismissal.
	 *
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-reviewed-pair-is-recorded-as-not-a-duplicate-and-stops-being-offered-req-dmd-003
	 */
	public function dismiss(string $register, string $schema): JSONResponse {
		$reason = (string)$this->request->getParam('reason', '');

		$pair    = $this->requestedPair(register: $register, schema: $schema);
		$refusal = $this->dismissRefusal(pair: $pair);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->storeDismissal(pair: $pair, reason: $reason);
	}//end dismiss()

	/**
	 * Why a dismissal is refused: the pair is not two different objects (400),
	 * or the caller is in none of the schema's dismiss groups (403).
	 *
	 * @param ReviewedPair $pair The two uuids and the register and schema references.
	 *
	 * @return JSONResponse|null The refusal, or null when the dismissal may proceed.
	 */
	private function dismissRefusal(ReviewedPair $pair): ?JSONResponse {
		if ($this->isTwoDifferentObjects(pair: $pair) === false) {
			return new JSONResponse(
				['error' => 'A dismissal needs two different objects.'],
				Http::STATUS_BAD_REQUEST
			);
		}

		if ($this->mayDismiss(register: $pair->registerSlug, schema: $pair->schemaSlug) === false) {
			return $this->notInADismissGroup();
		}

		return null;
	}//end dismissRefusal()

	/**
	 * Whether a pair names two objects, and not the same one twice.
	 *
	 * @param ReviewedPair $pair The two uuids.
	 *
	 * @return bool
	 */
	private function isTwoDifferentObjects(ReviewedPair $pair): bool {
		return $pair->first !== '' && $pair->second !== '' && $pair->first !== $pair->second;
	}//end isTwoDifferentObjects()

	/**
	 * The 403 for a caller in none of the groups the schema allows to dismiss pairs.
	 *
	 * @return JSONResponse
	 */
	private function notInADismissGroup(): JSONResponse {
		return new JSONResponse(
			['error' => 'You are not in a group this schema allows to dismiss duplicate pairs.'],
			Http::STATUS_FORBIDDEN
		);
	}//end notInADismissGroup()

	/**
	 * Store the dismissal of an allowed pair, fingerprinted as the scorer will compare it.
	 *
	 * @param ReviewedPair $pair   The two uuids and the register and schema references.
	 * @param string       $reason Why the reviewer judged them different.
	 *
	 * @return JSONResponse The stored dismissal, or 404 when either object cannot be read.
	 */
	private function storeDismissal(ReviewedPair $pair, string $reason): JSONResponse {
		$fingerprint = $this->fingerprintOf(pair: $pair);
		if ($fingerprint === null) {
			return new JSONResponse(
				['error' => 'One of the objects could not be read.'],
				Http::STATUS_NOT_FOUND
			);
		}

		$row = $this->services->dismissals->dismiss(pair: $pair, dismissal: $this->dismissalOf(fingerprint: $fingerprint, reason: $reason));
		return new JSONResponse($row);
	}//end storeDismissal()

	/**
	 * The dismissal record, made by the signed-in user.
	 *
	 * @param string $fingerprint The pair fingerprint.
	 * @param string $reason      Why the reviewer judged them different.
	 *
	 * @return PairDismissal
	 */
	private function dismissalOf(string $fingerprint, string $reason): PairDismissal {
		return new PairDismissal(
			fingerprint: $fingerprint,
			reason: $reason,
			dismissedBy: ((string)($this->services->session->userSession->getUser()?->getUID() ?? ''))
		);
	}//end dismissalOf()

	/**
	 * Undo a dismissal, so the pair is offered again.
	 *
	 * @param string $register Register reference.
	 * @param string $schema Schema reference.
	 *
	 * @return JSONResponse The updated dismissal, or 404 when there was none.
	 *
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-reviewed-pair-is-recorded-as-not-a-duplicate-and-stops-being-offered-req-dmd-003
	 */
	public function undismiss(string $register, string $schema): JSONResponse {
		$refusal = $this->undismissRefusal(register: $register, schema: $schema);
		if ($refusal !== null) {
			return $refusal;
		}

		$row = $this->services->dismissals->undismiss(
			pair: $this->requestedPair(register: $register, schema: $schema),
			reversedBy: ((string)($this->services->session->userSession->getUser()?->getUID() ?? ''))
		);

		if ($row === null) {
			return new JSONResponse(['error' => 'This pair has no dismissal to undo.'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($row);
	}//end undismiss()

	/**
	 * Why a reversal is refused: an object is missing from the request (400),
	 * or the caller is in none of the schema's dismiss groups (403).
	 *
	 * @param string $register Register reference.
	 * @param string $schema   Schema reference.
	 *
	 * @return JSONResponse|null The refusal, or null when the reversal may proceed.
	 */
	private function undismissRefusal(string $register, string $schema): ?JSONResponse {
		$objectA = (string)$this->request->getParam('objectA', '');
		$objectB = (string)$this->request->getParam('objectB', '');
		if ($objectA === '' || $objectB === '') {
			return new JSONResponse(['error' => 'A reversal needs two objects.'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->mayDismiss(register: $register, schema: $schema) === false) {
			return $this->notInADismissGroup();
		}

		return null;
	}//end undismissRefusal()

	/**
	 * The pair named by the request's `objectA` and `objectB`, in the register's and schema's dismissal scope.
	 *
	 * @param string $register Register reference.
	 * @param string $schema   Schema reference.
	 *
	 * @return ReviewedPair The two uuids with the register and schema slugs.
	 */
	private function requestedPair(string $register, string $schema): ReviewedPair {
		[$registerSlug, $schemaSlug] = $this->services->duplicates->dismissalScope(register: $register, schema: $schema);

		return new ReviewedPair(
			first: (string)$this->request->getParam('objectA', ''),
			second: (string)$this->request->getParam('objectB', ''),
			registerSlug: $registerSlug,
			schemaSlug: $schemaSlug
		);
	}//end requestedPair()

	/**
	 * Whether the caller is in a group the schema allows to dismiss pairs.
	 *
	 * A schema that names none allows nobody, which is the same posture
	 * `overrideGroups` takes on the create-time block: the absence of a
	 * declaration is a declaration, and an implicit administrator bypass would
	 * make it silently untrue.
	 *
	 * @param string $register Register reference.
	 * @param string $schema Schema reference.
	 *
	 * @return bool True when the caller may dismiss.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-reviewed-pair-is-recorded-as-not-a-duplicate-and-stops-being-offered-req-dmd-003
	 */
	private function mayDismiss(string $register, string $schema): bool {
		$groups = $this->dismissGroups(register: $register, schema: $schema);
		if ($groups === []) {
			return false;
		}

		$user = $this->services->session->userSession->getUser();
		if ($user === null) {
			return false;
		}

		return $this->isInAnyGroup(user: $user, groups: $groups);
	}//end mayDismiss()

	/**
	 * The schema's declared `dismissGroups`, or an empty list when it declares none.
	 *
	 * @param string $register Register reference.
	 * @param string $schema   Schema reference.
	 *
	 * @return array<mixed> The declared groups, unfiltered.
	 */
	private function dismissGroups(string $register, string $schema): array {
		$annotation = $this->services->duplicates->dedupAnnotation(register: $register, schema: $schema);
		$groups     = ($annotation['dismissGroups'] ?? null);
		if (is_array($groups) === false) {
			return [];
		}

		return $groups;
	}//end dismissGroups()

	/**
	 * Whether the user is in one of the named groups; names that are not a non-empty string are skipped.
	 *
	 * @param IUser        $user   The signed-in user.
	 * @param array<mixed> $groups The declared group names.
	 *
	 * @return bool True at the first group the user is in.
	 */
	private function isInAnyGroup(IUser $user, array $groups): bool {
		foreach ($groups as $group) {
			if (is_string($group) === false || $group === '') {
				continue;
			}

			if ($this->services->session->groupManager->isInGroup($user->getUID(), $group) === true) {
				return true;
			}
		}

		return false;
	}//end isInAnyGroup()

	/**
	 * The fingerprint of the pair being dismissed, computed by the SAME
	 * function the scorer will later compare against.
	 *
	 * @param ReviewedPair $pair The two uuids and the register and schema references.
	 *
	 * @return string|null The fingerprint, or null when either object cannot be read.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-reviewed-pair-is-recorded-as-not-a-duplicate-and-stops-being-offered-req-dmd-003
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function fingerprintOf(ReviewedPair $pair): ?string {
		try {
			$a = (new WriteCause())->asLookup(fn () => $this->services->objectService->find(id: $pair->first));
			$b = (new WriteCause())->asLookup(fn () => $this->services->objectService->find(id: $pair->second));
		} catch (Throwable $e) {
			return null;
		}

		if ($a === null || $b === null) {
			return null;
		}

		return $this->services->duplicates->pairFingerprint(
			payloads: [($a->getObject() ?? []), ($b->getObject() ?? [])],
			rules: $this->services->duplicates->effectiveRules(register: $pair->registerSlug, schema: $pair->schemaSlug)
		);
	}//end fingerprintOf()
}//end class

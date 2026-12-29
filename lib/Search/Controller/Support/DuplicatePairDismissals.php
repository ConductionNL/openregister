<?php

/**
 * OpenRegister duplicate controller services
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
use OCP\IUser;
use Throwable;

/**
 * Records a reviewed pair as not a duplicate, and answers who may: a member of
 * one of the schema's declared `dismissGroups`.
 *
 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-reviewed-pair-is-recorded-as-not-a-duplicate-and-stops-being-offered-req-dmd-003
 */
final class DuplicatePairDismissals {
	/**
	 * Constructor.
	 *
	 * @param DuplicateControllerServices $services The detection service, the dismissal store, the object facade and the session.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-reviewed-pair-is-recorded-as-not-a-duplicate-and-stops-being-offered-req-dmd-003
	 */
	public function __construct(
		private readonly DuplicateControllerServices $services,
	) {
	}//end __construct()

	/**
	 * Store the dismissal of an allowed pair, fingerprinted as the scorer will compare it.
	 *
	 * @param ReviewedPair $pair   The two uuids and the register and schema references.
	 * @param string       $reason Why the reviewer judged them different.
	 *
	 * @return JSONResponse The stored dismissal, or 404 when either object cannot be read.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-reviewed-pair-is-recorded-as-not-a-duplicate-and-stops-being-offered-req-dmd-003
	 */
	public function store(ReviewedPair $pair, string $reason): JSONResponse {
		$fingerprint = $this->fingerprintOf(pair: $pair);
		if ($fingerprint === null) {
			return new JSONResponse(
				['error' => 'One of the objects could not be read.'],
				Http::STATUS_NOT_FOUND
			);
		}

		$row = $this->services->dismissals->dismiss(pair: $pair, dismissal: $this->dismissalOf(fingerprint: $fingerprint, reason: $reason));
		return new JSONResponse($row);
	}//end store()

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
	public function mayDismiss(string $register, string $schema): bool {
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
		$annotation = $this->services->detection->duplicates->dedupAnnotation(register: $register, schema: $schema);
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

		return $this->services->detection->duplicates->pairFingerprint(
			payloads: [($a->getObject() ?? []), ($b->getObject() ?? [])],
			rules: $this->services->detection->duplicates->effectiveRules(register: $pair->registerSlug, schema: $pair->schemaSlug)
		);
	}//end fingerprintOf()
}//end class

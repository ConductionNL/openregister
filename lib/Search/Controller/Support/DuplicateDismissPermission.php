<?php

/**
 * OpenRegister DuplicateDismissPermission
 *
 * ADR-023: who may say "these are different" is a declaration on the schema
 * (`dismissGroups` in its `x-openregister-dedup` annotation), not an isAdmin()
 * in a controller. This reads that declaration and checks the signed-in user
 * against it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Search\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Search\Service\Quality\DuplicateDetectionServiceInterface;
use OCP\IUser;

/**
 * Whether the caller may dismiss or restore a duplicate pair of a schema.
 *
 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-reviewed-pair-is-recorded-as-not-a-duplicate-and-stops-being-offered-req-dmd-003
 */
final class DuplicateDismissPermission {
	/**
	 * Wire the annotation reader and the caller's session.
	 *
	 * @param DuplicateDetectionServiceInterface $duplicates The dedup service, for the schema's annotation.
	 * @param ControllerSession                  $session    The user session and group manager.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DuplicateDetectionServiceInterface $duplicates,
		private readonly ControllerSession $session,
	) {
	}//end __construct()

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

		$user = $this->session->userSession->getUser();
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
		$annotation = $this->duplicates->dedupAnnotation(register: $register, schema: $schema);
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

			if ($this->session->groupManager->isInGroup($user->getUID(), $group) === true) {
				return true;
			}
		}

		return false;
	}//end isInAnyGroup()
}//end class

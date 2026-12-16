<?php

/**
 * OpenRegister Example Set Admin Busy
 *
 * The sentence an occ command prints when a run of the same set, started over HTTP, is queued or running.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-the-occ-commands-share-the-admin-runs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;

/**
 * Says whether the admin path holds a set, so the shell never starts a second run of it.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-the-occ-commands-share-the-admin-runs
 */
final class ExampleSetAdminBusy {
	/**
	 * The refusal, or null when no run of the set is queued or running over HTTP.
	 *
	 * @param ExampleSetAdminServiceInterface|null $admin The admin service; null (older wiring) never refuses.
	 * @param string                               $set   The set id.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-the-occ-commands-share-the-admin-runs
	 */
	public static function message(?ExampleSetAdminServiceInterface $admin, string $set): ?string {
		$run = $admin?->activeRun(set: $set);
		if ($run === null) {
			return null;
		}

		$action = (string) ($run['action'] ?? 'run');
		$state  = (string) ($run['state'] ?? 'queued');

		return 'A '.$action.' of example set "'.$set.'" is '.$state.' from the web, so nothing was done here. '
			.'Wait until it finishes; openregister:example-set:list shows it.';
	}//end message()
}//end class

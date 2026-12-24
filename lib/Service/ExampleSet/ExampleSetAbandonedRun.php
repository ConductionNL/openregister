<?php

/**
 * OpenRegister Example Set Abandoned Run
 *
 * Tells a queued or running example-set run that is still alive from one whose
 * process died, and marks the dead one failed so the config line can queue it again.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/example-set-abandoned-run/specs/example-sets/spec.md#requirement-an-abandoned-run-does-not-block-the-config-line
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\IAppConfig;

/**
 * A run active for longer than ExampleSetConfigTrigger::ABANDONED_AFTER counts as abandoned.
 *
 * @spec openspec/changes/example-set-abandoned-run/specs/example-sets/spec.md#requirement-an-abandoned-run-does-not-block-the-config-line
 */
class ExampleSetAbandonedRun {
	/**
	 * Constructor.
	 *
	 * @param IAppConfig                      $appConfig Holds the run record.
	 * @param ExampleSetAdminServiceInterface $service   Reads the active run.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ExampleSetAdminServiceInterface $service,
	) {
	}//end __construct()

	/**
	 * Whether a set has an active run that turned out abandoned (and is now marked failed).
	 *
	 * @param string $set The set id.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/example-set-abandoned-run/specs/example-sets/spec.md#requirement-an-abandoned-run-does-not-block-the-config-line
	 */
	public function reclaims(string $set): bool {
		return $this->service->activeRun(set: $set) !== null && $this->stillActive(set: $set) === false;
	}//end reclaims()

	/**
	 * Whether a set's run is still active; a run active for longer than ABANDONED_AFTER is marked failed instead.
	 *
	 * @param string $set The set id.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/example-set-abandoned-run/specs/example-sets/spec.md#requirement-an-abandoned-run-does-not-block-the-config-line
	 */
	public function stillActive(string $set): bool {
		$run = $this->service->activeRun(set: $set);
		if ($run === null) {
			return false;
		}

		$since = (int) ($run['startedAt'] ?? $run['queuedAt'] ?? 0);
		if ($since === 0 || (time() - $since) < ExampleSetConfigTrigger::ABANDONED_AFTER) {
			return true;
		}

		$this->markFailed(set: $set, run: $run);
		return false;
	}//end stillActive()

	/**
	 * Store an abandoned run as failed, with an error that names the memory limit.
	 *
	 * The error in the stored run is the record of what happened; the trigger's
	 * report and its job's log line name the retry.
	 *
	 * @param string               $set The set id.
	 * @param array<string, mixed> $run The abandoned run, as activeRun() gave it.
	 *
	 * @return void
	 */
	private function markFailed(string $set, array $run): void {
		unset($run['passwordsWaiting']);
		$run['state'] = 'failed';
		$run['error'] = 'Abandoned: the run did not finish within '.ExampleSetConfigTrigger::ABANDONED_AFTER.' seconds; its process probably died'
			.' (memory_limit '.ini_get('memory_limit').', a restart or an upgrade).';
		$this->appConfig->setValueString(AppIdentity::APP_ID, ExampleSetAdminService::RUN_KEY_PREFIX.$set, json_encode($run, JSON_THROW_ON_ERROR));
	}//end markFailed()
}//end class

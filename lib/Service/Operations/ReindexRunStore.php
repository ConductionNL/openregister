<?php

/**
 * ReindexRunStore: keeps a reindex run's selection between its start and its run, and queues the run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Operations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Operations;

use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;

/**
 * The selection is kept in app config under the run's key rather than in the job
 * argument: a list of ids does not fit the job list's argument column. The run
 * forgets the key when it ends.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
 */
class ReindexRunStore {

	/**
	 * The app config key prefix the stored selections live under.
	 *
	 * @var string
	 */
	public const STORE_PREFIX = 'reindex_selection_';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $config Holds the selection between start and run.
	 * @param IJobList   $jobs   Queues the run.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly IJobList $jobs,
	) {
	}//end __construct()

	/**
	 * Store a selection under a new run key and queue the run for it.
	 *
	 * @param ReindexSelection $selection The selection.
	 * @param string           $actor     The administrator starting it.
	 *
	 * @return string The run key.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	public function queue(ReindexSelection $selection, string $actor): string {
		$runKey = bin2hex(random_bytes(8));
		$this->config->setValueArray(app: AppIdentity::APP_ID, key: self::STORE_PREFIX.$runKey, value: $selection->toArray(), lazy: true);
		$this->jobs->add(job: JobHandles::REINDEX_SELECTION, argument: ['run' => $runKey, 'actor' => $actor]);

		return $runKey;
	}//end queue()

	/**
	 * The selection stored for a run, or an empty array when it is no longer stored.
	 *
	 * @param string $runKey The run key.
	 *
	 * @return array<string, mixed> The stored selection.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	public function stored(string $runKey): array {
		return $this->config->getValueArray(app: AppIdentity::APP_ID, key: self::STORE_PREFIX.$runKey, default: [], lazy: true);
	}//end stored()

	/**
	 * Remove the selection stored for a run.
	 *
	 * @param string $runKey The run key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	public function forget(string $runKey): void {
		$this->config->deleteKey(app: AppIdentity::APP_ID, key: self::STORE_PREFIX.$runKey);
	}//end forget()
}//end class

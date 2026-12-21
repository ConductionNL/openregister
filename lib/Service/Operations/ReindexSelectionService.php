<?php

/**
 * ReindexSelectionService: re-extract the text, file text and embeddings of a selection of objects.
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
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Operations;

use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IUserManager;
use RuntimeException;

/**
 * Resolve, refuse or queue a selection, and run it object by object.
 *
 * The selection is resolved twice: once when it is posted, to refuse an
 * empty or oversized one with 400 while the administrator is still waiting,
 * and again when the run starts, because the objects it matches may have
 * changed in between and the run reindexes what is there now.
 *
 * The selection itself is kept in app config under the run's key rather than
 * in the job argument: a list of ids does not fit the job list's argument
 * column, and the run removes the key when it ends.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
 */
class ReindexSelectionService implements ReindexSelectionServiceInterface {

	/**
	 * Objects per batch, and how often the run writes its progress.
	 *
	 * @var integer
	 */
	public const PROGRESS_EVERY = 100;

	/**
	 * The app config key prefix the stored selections live under.
	 *
	 * @var string
	 */
	public const STORE_PREFIX = 'reindex_selection_';

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Runs the reindex as the administrator who started it.
	 * @param ReindexRun                $reindex Resolves, loads and reindexes the selection.
	 * @param IAppConfig                $config  Holds the selection between start and run.
	 * @param IJobList                  $jobs    Queues the run.
	 * @param IUserManager              $users   Finds the administrator when the run starts.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly ReindexRun $reindex,
		private readonly IAppConfig $config,
		private readonly IJobList $jobs,
		private readonly IUserManager $users,
	) {
	}//end __construct()

	/**
	 * Resolve the selection, refuse it when it is empty or too large, and queue its run.
	 *
	 * @param array<string, mixed> $params The request parameters: `register`, `schema`, `filters`, `ids`.
	 * @param string               $actor  The administrator starting it.
	 *
	 * @return array{run: string, kind: string, total: int} The queued run's key, the selection kind and the objects it holds.
	 *
	 * @throws ReindexRefusedException When the request is not exactly one selection, selects nothing or selects too much.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	#[\Override]
	public function start(array $params, string $actor): array {
		$selection = ReindexSelection::fromRequest(params: $params);
		$total = count($this->reindex->uuids(selection: $selection));

		if ($total > self::MAX_OBJECTS) {
			throw new ReindexRefusedException(
				message: 'This selection holds more than '.number_format(self::MAX_OBJECTS)
					.' objects, the most one reindex may take. Rebuild the whole index instead.'
			);
		}

		if ($total === 0) {
			throw new ReindexRefusedException(message: 'This selection holds no objects, so there is nothing to reindex.');
		}

		$runKey = bin2hex(random_bytes(8));
		$this->config->setValueArray(app: AppIdentity::APP_ID, key: self::STORE_PREFIX.$runKey, value: $selection->toArray(), lazy: true);
		$this->jobs->add(job: JobHandles::REINDEX_SELECTION, argument: ['run' => $runKey, 'actor' => $actor]);

		return ['run' => $runKey, 'kind' => $selection->kind, 'total' => $total];

	}//end start()

	/**
	 * Reindex the selection a queued run stored, as the administrator who started it.
	 *
	 * @param string   $runKey     The key start() returned.
	 * @param string   $actor      The administrator who started it.
	 * @param callable $onProgress Called with the progress details at the start, every 100 objects and at the end.
	 *
	 * @return ReindexProgress The counts at the end.
	 *
	 * @throws RuntimeException When the stored selection or the administrator is gone.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	#[\Override]
	public function run(string $runKey, string $actor, callable $onProgress): ReindexProgress {
		$key = self::STORE_PREFIX.$runKey;
		$stored = $this->config->getValueArray(app: AppIdentity::APP_ID, key: $key, default: [], lazy: true);

		try {
			if ($stored === []) {
				throw new RuntimeException('The selection of reindex run '.$runKey.' is no longer stored.');
			}

			$user = $this->users->get($actor);
			if ($user === null) {
				throw new RuntimeException('The account that started reindex run '.$runKey.' no longer exists.');
			}

			$selection = ReindexSelection::fromArray(stored: $stored);

			return $this->objects->runAs(
				$user,
				fn (): ReindexProgress => $this->reindex->reindexAll(selection: $selection, onProgress: $onProgress)
			);
		} finally {
			$this->config->deleteKey(app: AppIdentity::APP_ID, key: $key);
		}

	}//end run()
}//end class

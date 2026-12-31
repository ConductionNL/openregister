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

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IUserManager;
use RuntimeException;
use Throwable;

/**
 * Resolve, refuse or queue a selection, and run it object by object.
 *
 * The selection is resolved twice: once when it is posted, to refuse an
 * empty or oversized one with 400 while the administrator is still waiting,
 * and again when the run starts, because the objects it matches may have
 * changed in between and the run reindexes what is there now.
 *
 * The selection itself is kept, by ReindexRunStore, in app config under the run's key rather than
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
	public const STORE_PREFIX = ReindexRunStore::STORE_PREFIX;

	/**
	 * Resolves the selection to uuids and loads each batch.
	 *
	 * @var ReindexObjectLoader
	 */
	private readonly ReindexObjectLoader $loader;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects      Resolves and loads the selection, as the administrator who started it.
	 * @param ReindexRunStore           $runs         Holds the selection between start and run, and queues the run.
	 * @param ObjectReextraction        $reextraction Re-extracts an object's text and its files' text.
	 * @param IUserManager              $users        Finds the administrator when the run starts.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly ReindexRunStore $runs,
		private readonly ObjectReextraction $reextraction,
		private readonly IUserManager $users,
	) {
		$this->loader = new ReindexObjectLoader(objects: $objects);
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
		$total = count($this->loader->uuidsOf(selection: $selection));
		self::refuseSize(total: $total);

		$runKey = $this->runs->queue(selection: $selection, actor: $actor);

		return ['run' => $runKey, 'kind' => $selection->kind, 'total' => $total];

	}//end start()

	/**
	 * Refuse a selection that holds more objects than one reindex may take, or none at all.
	 *
	 * @param int $total The number of objects the selection holds.
	 *
	 * @return void
	 *
	 * @throws ReindexRefusedException When the selection is too large or empty.
	 */
	private static function refuseSize(int $total): void {
		if ($total > self::MAX_OBJECTS) {
			throw new ReindexRefusedException(
				message: 'This selection holds more than '.number_format(self::MAX_OBJECTS)
					.' objects, the most one reindex may take. Rebuild the whole index instead.'
			);
		}

		if ($total === 0) {
			throw new ReindexRefusedException(message: 'This selection holds no objects, so there is nothing to reindex.');
		}
	}//end refuseSize()

	/**
	 * Reindex the selection a queued run stored, as the administrator who started it.
	 *
	 * @param ReindexRun $run        The run key start() returned and the administrator who started it.
	 * @param callable   $onProgress Called with the progress details at the start, every 100 objects and at the end.
	 *
	 * @return ReindexProgress The counts at the end.
	 *
	 * @throws RuntimeException When the stored selection or the administrator is gone.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	#[\Override]
	public function run(ReindexRun $run, callable $onProgress): ReindexProgress {
		$stored = $this->runs->stored(runKey: $run->runKey);

		try {
			if ($stored === []) {
				throw new RuntimeException('The selection of reindex run '.$run->runKey.' is no longer stored.');
			}

			return $this->reindexAsActor(run: $run, stored: $stored, onProgress: $onProgress);
		} finally {
			$this->runs->forget(runKey: $run->runKey);
		}

	}//end run()

	/**
	 * Reindex a stored selection as the administrator who started the run.
	 *
	 * @param ReindexRun           $run        The run key and the administrator who started it.
	 * @param array<string, mixed> $stored     The selection the run stored.
	 * @param callable             $onProgress Called with the progress details.
	 *
	 * @return ReindexProgress The counts at the end.
	 *
	 * @throws RuntimeException When the administrator no longer exists.
	 */
	private function reindexAsActor(ReindexRun $run, array $stored, callable $onProgress): ReindexProgress {
		$user = $this->users->get($run->actor);
		if ($user === null) {
			throw new RuntimeException('The account that started reindex run '.$run->runKey.' no longer exists.');
		}

		$selection = ReindexSelection::fromArray(stored: $stored);

		return $this->objects->runAs(
			$user,
			fn (): ReindexProgress => $this->reindexAll(selection: $selection, onProgress: $onProgress)
		);
	}//end reindexAsActor()

	/**
	 * Reindex every object the selection holds now, batch by batch, reporting after each batch.
	 *
	 * @param ReindexSelection $selection  The selection.
	 * @param callable         $onProgress Called with the progress details.
	 *
	 * @return ReindexProgress The counts at the end.
	 */
	private function reindexAll(ReindexSelection $selection, callable $onProgress): ReindexProgress {
		$uuids = array_slice($this->loader->uuidsOf(selection: $selection), 0, self::MAX_OBJECTS);
		$progress = new ReindexProgress(total: count($uuids));
		$onProgress($progress->toArray());

		foreach (array_chunk($uuids, self::PROGRESS_EVERY) as $uuidsOfBatch) {
			$batch = $this->loader->batch(uuids: $uuidsOfBatch, selection: $selection);
			$this->reindexBatch(batch: $batch, progress: $progress);
			$onProgress($progress->toArray());
		}

		return $progress;

	}//end reindexAll()

	/**
	 * Reindex one batch, counting each object as done or failed with its reason.
	 *
	 * @param array<string, \OCA\OpenRegister\Db\ObjectEntity|null> $batch    The batch's objects keyed by uuid, null where one could not be read.
	 * @param ReindexProgress                                          $progress The counts.
	 *
	 * @return void
	 */
	private function reindexBatch(array $batch, ReindexProgress $progress): void {
		foreach ($batch as $uuid => $object) {
			if ($object === null) {
				$progress->failedOn(id: (string)$uuid, reason: 'The object was not found, or is no longer readable.');
				continue;
			}

			try {
				$this->reextraction->reextract(object: $object);
				$progress->succeeded();
			} catch (Throwable $failure) {
				$progress->failedOn(id: (string)$uuid, reason: substr($failure->getMessage(), 0, 300));
			}
		}

	}//end reindexBatch()
}//end class

<?php

/**
 * ReindexSelectionPass: one pass of a selection reindex, from resolving the
 * selection to re-extracting each object's text and its files' text.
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

use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\TextExtractionServiceInterface;
use OCP\IUser;
use Throwable;

/**
 * Resolves a reindex selection to its objects and re-extracts them batch by batch.
 *
 * Split from ReindexSelectionService, which refuses, stores and queues a
 * selection and starts its run as the administrator who asked for it.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
 */
final class ReindexSelectionPass
{

	/**
	 * Objects per batch, and how often the pass reports its progress.
	 *
	 * @var integer
	 */
	public const PROGRESS_EVERY = 100;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface      $objects   Resolves and loads the selection, as the administrator who started it.
	 * @param TextExtractionServiceInterface $extractor Re-extracts an object's and a file's text.
	 * @param ObjectFileRecordsInterface     $files     The files attached to an object.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly TextExtractionServiceInterface $extractor,
		private readonly ObjectFileRecordsInterface $files,
	) {
	}//end __construct()

	/**
	 * Reindex every object the selection holds now, as the given account.
	 *
	 * @param IUser            $user       The administrator who started the run.
	 * @param ReindexSelection $selection  The selection.
	 * @param callable         $onProgress Called with the progress details at the start and after each batch.
	 *
	 * @return ReindexProgress The counts at the end.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	public function runAs(IUser $user, ReindexSelection $selection, callable $onProgress): ReindexProgress {
		return $this->objects->runAs(
			$user,
			fn (): ReindexProgress => $this->reindexAll(selection: $selection, onProgress: $onProgress)
		);
	}//end runAs()

	/**
	 * Reindex every object the selection holds now, batch by batch, reporting after each batch.
	 *
	 * @param ReindexSelection $selection  The selection.
	 * @param callable         $onProgress Called with the progress details.
	 *
	 * @return ReindexProgress The counts at the end.
	 */
	private function reindexAll(ReindexSelection $selection, callable $onProgress): ReindexProgress {
		$uuids = array_slice($this->uuidsOf(selection: $selection), 0, ReindexSelectionServiceInterface::MAX_OBJECTS);
		$progress = new ReindexProgress(total: count($uuids));
		$onProgress($progress->toArray());

		foreach (array_chunk($uuids, self::PROGRESS_EVERY) as $batch) {
			$this->reindexBatch(batch: $batch, selection: $selection, progress: $progress);
			$onProgress($progress->toArray());
		}

		return $progress;

	}//end reindexAll()

	/**
	 * Reindex one batch, counting each object as done or failed with its reason.
	 *
	 * @param array<int, string> $batch     The uuids of the batch.
	 * @param ReindexSelection   $selection The selection, whose register and schema scope the read.
	 * @param ReindexProgress    $progress  The counts.
	 *
	 * @return void
	 */
	private function reindexBatch(array $batch, ReindexSelection $selection, ReindexProgress $progress): void {
		$objects = $this->load(uuids: $batch, selection: $selection);

		foreach ($batch as $uuid) {
			$object = ($objects[$uuid] ?? null);
			if ($object === null) {
				$progress->failedOn(id: $uuid, reason: 'The object was not found, or is no longer readable.');
				continue;
			}

			try {
				$this->reindexObject(object: $object);
				$progress->succeeded();
			} catch (Throwable $failure) {
				$progress->failedOn(id: $uuid, reason: substr($failure->getMessage(), 0, 300));
			}
		}

	}//end reindexBatch()

	/**
	 * Re-extract one object's text and the text of every file attached to it.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return void
	 *
	 * @throws Throwable Whatever an extraction threw.
	 */
	private function reindexObject(ObjectEntity $object): void {
		$uuid = (string)$object->getUuid();
		$this->extractor->extractObject(objectId: (int)$object->getId(), forceReExtract: true);

		$fileIds = ($this->files->getFileIdsForObjects(uuids: [$uuid])[$uuid] ?? []);
		foreach ($fileIds as $fileId) {
			$this->extractor->reextractFile(fileId: (int)$fileId);
		}

	}//end reindexObject()

	/**
	 * The uuids a selection resolves to now, one more than the ceiling at most.
	 *
	 * @param ReindexSelection $selection The selection.
	 *
	 * @return array<int, string> The uuids.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	public function uuidsOf(ReindexSelection $selection): array {
		if ($selection->kind === ReindexSelection::KIND_IDS) {
			return $selection->ids;
		}

		$query = $selection->query();
		$query['_limit'] = (ReindexSelectionServiceInterface::MAX_OBJECTS + 1);

		return array_keys($this->entitiesByUuid(found: $this->objects->searchObjects(query: $query)));

	}//end uuidsOf()

	/**
	 * Load a batch of named objects, scoped to the selection's register and schema, keyed by uuid.
	 *
	 * An object the administrator may not read, or that is gone, does not come
	 * back, and the batch counts it as failed.
	 *
	 * @param array<int, string> $uuids     The uuids of the batch.
	 * @param ReindexSelection   $selection The selection.
	 *
	 * @return array<string, ObjectEntity> The objects, keyed by uuid.
	 */
	private function load(array $uuids, ReindexSelection $selection): array {
		if ($selection->kind === ReindexSelection::KIND_IDS) {
			return $this->loadByUuid(uuids: $uuids);
		}

		return $this->entitiesByUuid(
			found: $this->objects->searchObjects(
				query: $selection->scope(),
				options: new SearchOptions(selection: new ObjectSelection(ids: $uuids))
			)
		);

	}//end load()

	/**
	 * Load named objects one by one, wherever they are stored.
	 *
	 * An id selection names no register or schema, and a search without them
	 * does not reach the per-schema tables, so every id came back missing. A
	 * find by uuid resolves the object's own table; it runs as the
	 * administrator, so what they may not read stays missing.
	 *
	 * @param array<int, string> $uuids The uuids of the batch.
	 *
	 * @return array<string, ObjectEntity> The objects, keyed by uuid.
	 */
	private function loadByUuid(array $uuids): array {
		$objects = [];
		foreach ($uuids as $uuid) {
			try {
				$object = $this->objects->findSilent(id: $uuid);
			} catch (Throwable) {
				continue;
			}

			$objects[$uuid] = $object;
		}

		return $objects;

	}//end loadByUuid()

	/**
	 * The objects of a search answer keyed by uuid, skipping anything that is no object.
	 *
	 * @param array<int|string, mixed>|int $found The search answer; a count is no objects.
	 *
	 * @return array<string, ObjectEntity> The objects, keyed by uuid.
	 */
	private function entitiesByUuid(array|int $found): array {
		if (is_array($found) === false) {
			return [];
		}

		$objects = [];
		foreach ($found as $object) {
			if ($object instanceof ObjectEntity) {
				$objects[(string)$object->getUuid()] = $object;
			}
		}

		return $objects;

	}//end entitiesByUuid()
}//end class

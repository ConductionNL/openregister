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
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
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
	 * @param ObjectOperationsInterface $objects    Resolves and loads the selection, as the administrator who started it.
	 * @param ReindexObjectExtraction   $extraction Re-extracts one object's text and its files' text.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly ReindexObjectExtraction $extraction,
	) {
	}//end __construct()

	/**
	 * Run a reindex as the given account, so the selection is read with that account's rights.
	 *
	 * @param IUser    $user    The administrator who started the run.
	 * @param callable $reindex The reindex to run, returning its progress.
	 *
	 * @return ReindexProgress The counts at the end.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	public function runAs(IUser $user, callable $reindex): ReindexProgress {
		return $this->objects->runAs($user, $reindex);
	}//end runAs()

	/**
	 * Reindex every object the selection holds now, batch by batch, reporting after each batch.
	 *
	 * @param ReindexSelection $selection  The selection.
	 * @param callable         $onProgress Called with the progress details at the start and after each batch.
	 *
	 * @return ReindexProgress The counts at the end.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	public function reindexAll(ReindexSelection $selection, callable $onProgress): ReindexProgress {
		$uuids = array_slice($this->uuidsOf(selection: $selection), 0, ReindexSelectionServiceInterface::MAX_OBJECTS);
		$progress = new ReindexProgress(total: count($uuids));
		$onProgress($progress->toArray());

		foreach (array_chunk($uuids, self::PROGRESS_EVERY) as $batch) {
			$this->reindexBatch(found: $this->batchOf(batch: $batch, selection: $selection), progress: $progress);
			$onProgress($progress->toArray());
		}

		return $progress;

	}//end reindexAll()

	/**
	 * Each uuid of a batch, in order, with its loaded object or null when it did not load.
	 *
	 * @param array<int, string> $batch     The uuids of the batch.
	 * @param ReindexSelection   $selection The selection, whose register and schema scope the read.
	 *
	 * @return array<int, array{0: string, 1: ObjectEntity|null}> The uuid and object pairs.
	 */
	private function batchOf(array $batch, ReindexSelection $selection): array {
		$objects = $this->load(uuids: $batch, selection: $selection);

		return array_map(static fn ($uuid): array => [$uuid, ($objects[$uuid] ?? null)], $batch);

	}//end batchOf()

	/**
	 * Reindex one batch, counting each object as done or failed with its reason.
	 *
	 * @param array<int, array{0: string, 1: ObjectEntity|null}> $found    The batch's uuids with their objects.
	 * @param ReindexProgress                                    $progress The counts.
	 *
	 * @return void
	 */
	private function reindexBatch(array $found, ReindexProgress $progress): void {
		foreach ($found as [$uuid, $object]) {
			if ($object === null) {
				$progress->failedOn(id: $uuid, reason: 'The object was not found, or is no longer readable.');
				continue;
			}

			try {
				$this->extraction->reindex(object: $object);
				$progress->succeeded();
			} catch (Throwable $failure) {
				$progress->failedOn(id: $uuid, reason: substr($failure->getMessage(), 0, 300));
			}
		}

	}//end reindexBatch()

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

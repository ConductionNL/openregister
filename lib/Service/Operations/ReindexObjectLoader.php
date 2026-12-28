<?php

/**
 * ReindexObjectLoader: resolves a reindex selection to uuids and loads the objects of a batch.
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
use Throwable;

/**
 * Reads the objects a reindex selection names, as the administrator running it.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
 */
class ReindexObjectLoader {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Resolves and loads the selection, as the administrator who started it.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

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
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	public function load(array $uuids, ReindexSelection $selection): array {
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
	 * Load a batch and list every uuid of it, with null where the object could not be read.
	 *
	 * @param array<int, string> $uuids     The uuids of the batch.
	 * @param ReindexSelection   $selection The selection.
	 *
	 * @return array<string, ObjectEntity|null> The objects keyed by uuid, in the batch's order.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	public function batch(array $uuids, ReindexSelection $selection): array {
		$loaded = $this->load(uuids: $uuids, selection: $selection);
		$batch = [];
		foreach ($uuids as $uuid) {
			$batch[$uuid] = ($loaded[$uuid] ?? null);
		}

		return $batch;

	}//end batch()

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

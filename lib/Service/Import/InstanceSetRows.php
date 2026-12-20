<?php

/**
 * OpenRegister instance set rows
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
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

namespace OCA\OpenRegister\Service\Import;

/**
 * Reads what an instance-set register import wrote: the report row of every
 * schema and object, the first register's id, and the objects the import
 * left unwritten (no slug) with the schema each belongs to. Split out of
 * InstanceSetLoader.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class InstanceSetRows {
	/**
	 * The schema ids the import wrote, by slug.
	 *
	 * @param array<string, mixed> $result The configuration import's result.
	 *
	 * @return array<string, int> The ids.
	 */
	public function schemaIdsBySlug(array $result): array {
		$schemaIds = [];
		foreach ((array)($result['schemas'] ?? []) as $schema) {
			$schemaIds[(string)$schema->getSlug()] = (int)$schema->getId();
		}

		return $schemaIds;
	}//end schemaIdsBySlug()

	/**
	 * The exported objects the configuration import leaves alone: with an id, of a written schema, without a slug.
	 *
	 * @param array<string, mixed> $export    The register export.
	 * @param array<string, int>   $schemaIds The written schemas' ids by slug.
	 *
	 * @return list<array{0: string, 1: array<string, mixed>, 2: int}> Each object's uuid, the object and its schema id.
	 */
	public function unlistedObjects(array $export, array $schemaIds): array {
		$unlisted = [];
		foreach ((array)($export['components']['objects'] ?? []) as $object) {
			$uuid     = ExportedObjectUuid::of(object: $object);
			$schemaId = ($schemaIds[(string)($object['@self']['schema'] ?? '')] ?? null);
			if ($uuid !== null && $schemaId !== null && empty($object['@self']['slug'] ?? null) === true) {
				$unlisted[] = [$uuid, $object, $schemaId];
			}
		}

		return $unlisted;
	}//end unlistedObjects()

	/**
	 * One row per schema the import wrote or refused.
	 *
	 * @param array<string, mixed> $result The configuration import's result.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function schemaRows(array $result): array {
		$rows = [];
		foreach ((array)($result['schemas'] ?? []) as $schema) {
			$rows[] = ['kind' => 'schema', 'item' => (string)$schema->getSlug(), 'status' => 'loaded'];
		}

		foreach ((array)($result['failed']['schemas'] ?? []) as $failed) {
			$rows[] = [
				'kind'   => 'schema',
				'item'   => (string)($failed['slug'] ?? $failed['key'] ?? ''),
				'status' => 'failed',
				'error'  => (string)($failed['error'] ?? ''),
			];
		}

		return $rows;
	}//end schemaRows()

	/**
	 * What reached the store, by uuid: the import's own objects (true), and
	 * the loader's own saves (true, or the error).
	 *
	 * @param array<string, mixed>       $result The configuration import's result.
	 * @param array<string, true|string> $saved  The loader's own saves by uuid: true, or the error.
	 *
	 * @return array<string, true|string>
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function written(array $result, array $saved): array {
		$written = $saved;
		foreach ((array)($result['objects'] ?? []) as $object) {
			$written[(string)$object->getUuid()] = true;
		}

		return $written;
	}//end written()

	/**
	 * One row per object in the export: loaded when the import or the loader wrote it, failed with its error, else skipped.
	 *
	 * @param array<string, mixed>       $export The register's configuration export.
	 * @param array<string, true|string> $written What reached the store, from written().
	 *
	 * @return list<array<string, mixed>>
	 */
	public function objectRows(array $export, array $written): array {
		$rows = [];
		foreach ((array)($export['components']['objects'] ?? []) as $object) {
			$rows[] = $this->objectRow(object: $object, written: $written);
		}

		return $rows;
	}//end objectRows()

	/**
	 * The row of one exported object: failed without an id or with a save error, loaded when written, else skipped.
	 *
	 * @param mixed                      $object  The exported object.
	 * @param array<string, true|string> $written Per uuid, true when written or the save error.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function objectRow(mixed $object, array $written): array {
		$uuid = ExportedObjectUuid::of(object: $object);
		if ($uuid === null) {
			return ['kind' => 'object', 'item' => '', 'status' => 'failed', 'error' => 'The object carries no id.'];
		}

		if (is_string($written[$uuid] ?? null) === true) {
			return ['kind' => 'object', 'item' => $uuid, 'status' => 'failed', 'error' => $written[$uuid]];
		}

		$status = 'skipped';
		if (isset($written[$uuid]) === true) {
			$status = 'loaded';
		}

		return ['kind' => 'object', 'item' => $uuid, 'status' => $status];
	}//end objectRow()

	/**
	 * The id of the register the import wrote, when it wrote one.
	 *
	 * @param array<string, mixed> $result The configuration import's result.
	 *
	 * @return int|null
	 */
	public function firstRegisterId(array $result): ?int {
		foreach ((array)($result['registers'] ?? []) as $register) {
			return (int)$register->getId();
		}

		return null;
	}//end firstRegisterId()
}//end class

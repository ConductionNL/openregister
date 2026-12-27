<?php

/**
 * A set of object index rows: the uuids of one magic table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * The register and schema ids of one magic table and the uuids in it.
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */
final readonly class ObjectIndexRowSet {
	/**
	 * Constructor.
	 *
	 * @param array{0: int, 1: int} $ids   The register id and the schema id.
	 * @param array<int, mixed>     $uuids The uuids of the rows.
	 */
	public function __construct(
		public array $ids,
		public array $uuids,
	) {
	}//end __construct()

	/**
	 * The same rows split into sets of at most $size uuids each.
	 *
	 * @param int $size The most uuids in one set.
	 *
	 * @return array<int, ObjectIndexRowSet>
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function chunks(int $size): array {
		$sets = [];
		foreach (array_chunk(array_values(array_map('strval', $this->uuids)), $size) as $chunk) {
			$sets[] = new self(ids: $this->ids, uuids: $chunk);
		}

		return $sets;
	}//end chunks()
}//end class

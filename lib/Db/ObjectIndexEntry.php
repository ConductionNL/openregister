<?php

/**
 * One object index entry as ObjectIndexMapper writes it.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * The register and schema of a magic table, a row's uuid in it, and the index columns to set.
 *
 * @spec openspec/changes/object-write-at-instance-floor/tasks.md
 */
final readonly class ObjectIndexEntry {
	/**
	 * Constructor.
	 *
	 * @param array{0: int, 1: int} $ids    The register and schema ids.
	 * @param string                $uuid   The row's uuid.
	 * @param array<string, mixed>  $values The index columns to set (slug, uri, deleted_at).
	 */
	public function __construct(
		public array $ids,
		public string $uuid,
		public array $values,
	) {
	}//end __construct()
}//end class

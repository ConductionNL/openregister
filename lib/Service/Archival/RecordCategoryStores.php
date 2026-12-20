<?php

/**
 * OpenRegister archival domain: where a record category write loads and stores the record.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git_id>
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\MagicTableResaveInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use Throwable;

/**
 * The two Core ports a record category write goes through: one loads the record, one stores it.
 *
 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
 */
final class RecordCategoryStores {
	/**
	 * Bundle the ports.
	 *
	 * @param ObjectReaderInterface     $reader       Loads the record.
	 * @param MagicTableResaveInterface $store        Stores the record.
	 * @param SchemaMapperInterface     $schemaMapper Loads the record's schema.
	 *
	 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
	 */
	public function __construct(
		public readonly ObjectReaderInterface $reader,
		public readonly MagicTableResaveInterface $store,
		public readonly SchemaMapperInterface $schemaMapper,
	) {
	}//end __construct()

	/**
	 * The record and its schema, or null when either cannot be loaded.
	 *
	 * @param string $id The record uuid.
	 *
	 * @return array{0: ObjectEntity, 1: Schema}|null The record and its schema.
	 *
	 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
	 */
	public function recordWithSchema(string $id): ?array {
		try {
			$object = $this->reader->find($id, null, null, false, false, false);
			return [$object, $this->schemaMapper->find(id: (string)$object->getSchema())];
		} catch (Throwable) {
			return null;
		}
	}//end recordWithSchema()
}//end class

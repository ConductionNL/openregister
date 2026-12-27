<?php

/**
 * SchemaChangelogRecorderInterface: writes and reads a schema's changelog entries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use DateTime;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Service\Schema\SchemaChangeRecord;

/**
 * The changelog persistence the schema-update gate records through.
 *
 * Callers outside Core (the built-in integration wiring) name this contract,
 * never the recorder class itself (ADR-013 Rule 1).
 */
interface SchemaChangelogRecorderInterface {

	/**
	 * Record a classified change on a schema.
	 *
	 * @param int                $schemaId The schema id.
	 * @param SchemaChangeRecord $record   The classified change.
	 *
	 * @return SchemaChangelog|null The recorded entry, or null for a no-op.
	 */
	public function record(int $schemaId, SchemaChangeRecord $record): ?SchemaChangelog;

	/**
	 * The newest breaking change recorded on a schema since a moment, or null when there is none.
	 *
	 * @param int      $schemaId The schema id.
	 * @param DateTime $since    The earliest moment that counts.
	 *
	 * @return SchemaChangelog|null
	 */
	public function latestBreakingSince(int $schemaId, DateTime $since): ?SchemaChangelog;
}//end interface

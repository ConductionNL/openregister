<?php
/**
 * SchemaChangelogRecorderInterface: where a schema's changelog entries are written and read back.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use DateTime;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Service\Schema\SchemaChangeRecord;

/**
 * A schema's changelog as the versioning service uses it: record a change set, and find the
 * newest breaking change since a moment. Wiring outside Core names this port, not the recorder.
 */
interface SchemaChangelogRecorderInterface
{
	/**
	 * Record a changelog entry for a change that has changes.
	 *
	 * @param int                $schemaId The schema id.
	 * @param SchemaChangeRecord $record   The change set, acknowledgement, version and origin.
	 *
	 * @return SchemaChangelog|null The recorded entry, or null when the write failed.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function record(int $schemaId, SchemaChangeRecord $record): ?SchemaChangelog;

	/**
	 * The newest breaking change recorded on a schema since a moment, or null when there is none.
	 *
	 * @param int      $schemaId The schema id.
	 * @param DateTime $since    The earliest moment that counts.
	 *
	 * @return SchemaChangelog|null
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-clients-see-a-breaking-change-on-the-schemas-responses
	 */
	public function latestBreakingSince(int $schemaId, DateTime $since): ?SchemaChangelog;
}//end interface

<?php

/**
 * SchemaChangelogRecorderInterface
 *
 * The schema changelog's writer and its latest-breaking-change reader, as the
 * built-in integration wiring and the schema versioning service see them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use DateTime;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Service\Schema\SchemaChangeRecord;

/**
 * Record an applied schema change and find the latest breaking one.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface SchemaChangelogRecorderInterface {

	/**
	 * Record a changelog entry for a change that has changes.
	 *
	 * @param int                $schemaId The schema id.
	 * @param SchemaChangeRecord $record   The change set, acknowledgement, version and origin.
	 *
	 * @return SchemaChangelog|null The recorded entry, or null when the write failed.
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

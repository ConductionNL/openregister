<?php

/**
 * SchemaChangelogInterface: one role of SchemaEvolutionInterface.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use DateTime;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Service\Schema\SchemaChangeRecord;

/**
 * Record a schema change and find the latest breaking one.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\SchemaEvolutionInterface}, which extends it.
 */
interface SchemaChangelogInterface {

	/**
	 * Write a change to the schema's changelog; null when nothing changed.
	 *
	 * @param int                $schemaId The schema.
	 * @param SchemaChangeRecord $record   The change.
	 *
	 * @return SchemaChangelog|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function recordChange(int $schemaId, SchemaChangeRecord $record): ?SchemaChangelog;

	/**
	 * The newest breaking change recorded on a schema since a moment, or null when there is none.
	 *
	 * @param int      $schemaId The schema.
	 * @param DateTime $since    The earliest moment that counts.
	 *
	 * @return SchemaChangelog|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function latestBreakingSince(int $schemaId, DateTime $since): ?SchemaChangelog;
}//end interface

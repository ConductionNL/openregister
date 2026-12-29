<?php

/**
 * SchemaVersioningService — the shared gate + changelog for schema updates.
 *
 * Wraps the pure {@see SchemaDiffService} with the persistence and gating
 * that every schema-update entry point (controller update, uploadUpdate,
 * the runtime schema API, configuration import) funnels through:
 *
 *  - diff the incoming definition against the stored schema and classify it;
 *  - enforce the breaking-change acknowledgement gate (throws
 *    {@see BreakingSchemaChangeException} on an unacknowledged breaking
 *    change, surfacing the invalid-object count from the latest revalidation
 *    run when one exists);
 *  - compute the next semantic version;
 *  - record the classified changelog entry (with acknowledging actor when
 *    breaking) once the update has been applied.
 *
 * The configuration-import carve-out lets an app implicitly acknowledge
 * breaking changes to schemas it owns (its own register) so app upgrades
 * stay unblocked, while foreign edits remain gated.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use DateTime;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Exception\BreakingSchemaChangeException;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangeClassifierInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogRecorderInterface;

/**
 * Shared schema-update gate + changelog recorder.
 *
 * Implements the two Kernel ports so a caller in another area (the configuration
 * import) can classify and record a change without naming this Core class.
 */
class SchemaVersioningService implements SchemaChangeClassifierInterface, SchemaChangelogInterface {
	/**
	 * Pure diff/classification: constructor-less, so it is built here, not injected.
	 *
	 * @var SchemaDiffService
	 */
	private readonly SchemaDiffService $diffService;

	/**
	 * Reads the invalid count of the latest completed revalidation, built here from the run ledger.
	 *
	 * @var SchemaRevalidationCount
	 */
	private readonly SchemaRevalidationCount $revalidation;

	/**
	 * Constructor.
	 *
	 * @param SchemaChangelogRecorderInterface $changelog Changelog persistence, actor resolution and warnings.
	 * @param SchemaPopulationRuns    $runs      The run ledger (for invalid counts).
	 */
	public function __construct(
		private readonly SchemaChangelogRecorderInterface $changelog,
		private readonly SchemaPopulationRuns $runs,
	) {
		$this->diffService = new SchemaDiffService();
		$this->revalidation = new SchemaRevalidationCount(runs: $this->runs);
	}//end __construct()

	/**
	 * Diff the incoming definition against the stored schema.
	 *
	 * @param Schema             $existing The stored schema.
	 * @param IncomingDefinition $incoming The incoming definition (properties/required) and its declared renames.
	 *
	 * @return SchemaChangeSet The classified change set.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	#[\Override]
	public function classify(Schema $existing, IncomingDefinition $incoming): SchemaChangeSet {
		$old = [
			'properties' => ($existing->getProperties()),
			'required' => ($existing->getRequired()),
		];

		return $this->diffService->diff($old, $incoming->definition, $incoming->renames);
	}//end classify()

	/**
	 * Enforce the breaking-change acknowledgement gate on a change record.
	 *
	 * @param int                $schemaId The schema id (for invalid-count lookup).
	 * @param SchemaChangeRecord $record   The change set and whether it was acknowledged.
	 *
	 * @return void
	 *
	 * @throws BreakingSchemaChangeException When breaking and unacknowledged.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	#[\Override]
	public function gateChange(int $schemaId, SchemaChangeRecord $record): void {
		if ($record->changeSet->isBreaking() === false) {
			return;
		}

		if ($record->acknowledged === true) {
			return;
		}

		throw new BreakingSchemaChangeException(
			changes: $record->changeSet->getChanges(),
			invalidCount: $this->revalidation->latestInvalidCount(schemaId: $schemaId)
		);

	}//end gateChange()

	/**
	 * Compute the next version for a schema given a change set.
	 *
	 * @param Schema $existing The stored schema.
	 * @param SchemaChangeSet $changeSet The classified change set.
	 *
	 * @return string The next version.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	#[\Override]
	public function nextVersion(Schema $existing, SchemaChangeSet $changeSet): string {
		return $this->diffService->nextVersion($existing->getVersion(), $changeSet);
	}//end nextVersion()

	/**
	 * Record a changelog entry for an applied schema change.
	 *
	 * No entry is written for a metadata-only (no structural change) update.
	 *
	 * @param int                $schemaId The schema id.
	 * @param SchemaChangeRecord $record   The change set, acknowledgement, resulting version and origin.
	 *
	 * @return SchemaChangelog|null The recorded entry, or null for a no-op.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	#[\Override]
	public function recordChange(int $schemaId, SchemaChangeRecord $record): ?SchemaChangelog {
		if ($record->changeSet->hasChanges() === false) {
			return null;
		}

		return $this->changelog->record(schemaId: $schemaId, record: $record);
	}//end recordChange()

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
	#[\Override]
	public function latestBreakingSince(int $schemaId, DateTime $since): ?SchemaChangelog {
		return $this->changelog->latestBreakingSince(schemaId: $schemaId, since: $since);
	}//end latestBreakingSince()

}//end class

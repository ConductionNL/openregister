<?php

/**
 * OpenRegister Schema Import — ReimportGate.
 *
 * The schema update gate a reimport passes: classification, the breaking gate, the version bump, the changelog row and the change notice.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Check;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\BreakingSchemaChangeException;
use OCA\OpenRegister\Service\Schema\IncomingDefinition;
use OCA\OpenRegister\Service\Schema\SchemaChangeNoticeService;
use OCA\OpenRegister\Service\Schema\SchemaChangeRecord;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;

/**
 * Applies the rules every definition update follows to a reimport.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
class ReimportGate {

	/**
	 * Constructor.
	 *
	 * @param SchemaVersioningService   $versioning Classifies, gates, versions and logs definition changes.
	 * @param SchemaChangeNoticeService $notices    Tells the people who build on the schema about a breaking change.
	 */
	public function __construct(
		private readonly SchemaVersioningService $versioning,
		private readonly SchemaChangeNoticeService $notices,
	) {
	}//end __construct()

	/**
	 * Classify the merge, refuse an unacknowledged breaking one and bump the version.
	 *
	 * @param Schema       $schema The stored schema, still holding its current definition.
	 * @param ReimportPlan $plan   The plan.
	 *
	 * @return ReimportPlan The plan with its change set.
	 *
	 * @throws BreakingSchemaChangeException When the merge is breaking and not acknowledged.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function pass(Schema $schema, ReimportPlan $plan): ReimportPlan {
		$incoming = new IncomingDefinition(definition: ['properties' => $plan->properties, 'required' => $schema->getRequired()]);
		$changeSet = $this->versioning->classify(existing: $schema, incoming: $incoming);
		try {
			$record = new SchemaChangeRecord(changeSet: $changeSet, acknowledged: $plan->request->acknowledgeBreaking);
			$this->versioning->gateChange(schemaId: (int) $schema->getId(), record: $record);
		} catch (BreakingSchemaChangeException $e) {
			throw $e->withReach(reach: $this->reach(schema: $schema));
		}

		if ($changeSet->hasChanges() === true) {
			$schema->setVersion($this->versioning->nextVersion(existing: $schema, changeSet: $changeSet));
		}

		return $plan->withChangeSet(changeSet: $changeSet);
	}//end pass()

	/**
	 * Log the written change and queue the notice of an acknowledged breaking one.
	 *
	 * @param Schema       $schema The written schema.
	 * @param ReimportPlan $plan   The passed plan.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function record(Schema $schema, ReimportPlan $plan): void {
		if ($plan->changeSet === null) {
			return;
		}

		$record = new SchemaChangeRecord(
			changeSet: $plan->changeSet,
			acknowledged: $plan->request->acknowledgeBreaking,
			version: $schema->getVersion(),
			origin: 'source merge'
		);
		$entry = $this->versioning->recordChange(schemaId: (int) $schema->getId(), record: $record);
		if ($entry !== null && $plan->request->acknowledgeBreaking === true && $plan->changeSet->isBreaking() === true) {
			$this->notices->queue(entry: $entry, note: $plan->request->changeNotice);
		}
	}//end record()

	/**
	 * Who a breaking change would reach; nothing when that cannot be told.
	 *
	 * @param Schema $schema The stored schema.
	 *
	 * @return array<string, mixed>
	 */
	private function reach(Schema $schema): array {
		try {
			return $this->notices->reach(schema: $schema);
		} catch (\Throwable) {
			return [];
		}
	}//end reach()

}//end class

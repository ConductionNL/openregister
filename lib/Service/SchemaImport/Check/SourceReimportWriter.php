<?php

/**
 * OpenRegister Schema Import — SourceReimportWriter.
 *
 * Writes a passed reimport through the schema store: definition, provenance, version, changelog.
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
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\BreakingSchemaChangeException;

/**
 * The write half of POST /api/schemas/{id}/reimport.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
class SourceReimportWriter {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemas The schema store; update() fires the audited update event.
	 * @param ReimportGate          $gate    The update gate.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly ReimportGate $gate,
	) {
	}//end __construct()

	/**
	 * Gate, write and log one reimport.
	 *
	 * @param Schema       $schema The stored schema.
	 * @param ReimportPlan $plan   The plan.
	 *
	 * @return array<string, mixed> The written schema.
	 *
	 * @throws BreakingSchemaChangeException When the merge is breaking and not acknowledged.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function write(Schema $schema, ReimportPlan $plan): array {
		$plan = $this->gate->pass(schema: $schema, plan: $plan);
		$configuration = ($schema->getConfiguration() ?? []);
		$configuration['importSource'] = $plan->importSource;

		$schema->setProperties($plan->properties);
		$schema->setConfiguration($configuration);
		$schema = $this->schemas->update($schema);
		$this->gate->record(schema: $schema, plan: $plan);

		return $schema->jsonSerialize();
	}//end write()

}//end class

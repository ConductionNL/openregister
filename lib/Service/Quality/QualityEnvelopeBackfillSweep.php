<?php

/**
 * OpenRegister QualityEnvelopeBackfillSweep
 *
 * Runs the quality envelope backfill over every register and each of its schemas.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Quality;

use DateTimeImmutable;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Every register's schemas, each handed to the pair backfill (which skips a schema without a quality annotation).
 *
 * Registers and schemas are read across organisations: the backfill is platform work, not a user's request.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Quality
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */
final class QualityEnvelopeBackfillSweep {
	/**
	 * Constructor.
	 *
	 * @param QualityScopeMappers        $mappers The register and schema lookups.
	 * @param QualityEnvelopeBackfillRun $run     Backfills one register and schema.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly QualityScopeMappers $mappers,
		private readonly QualityEnvelopeBackfillRun $run,
	) {
	}//end __construct()

	/**
	 * Backfill every register's schemas.
	 *
	 * @param DateTimeImmutable $now When the envelopes are written.
	 *
	 * @return int The number of envelopes written.
	 *
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	public function all(DateTimeImmutable $now): int {
		$written = 0;
		foreach ($this->mappers->registerMapper->findAll([], false) as $register) {
			if ($register instanceof Register === false || $register->getSchemas() === []) {
				continue;
			}

			$schemas = $this->mappers->schemaMapper->findMultiple(ids: $register->getSchemas(), _rbac: false, _multitenancy: false);
			foreach ($schemas as $schema) {
				if ($schema instanceof Schema === true) {
					$written += $this->run->pair(register: $register, schema: $schema, now: $now);
				}
			}
		}

		return $written;
	}//end all()
}//end class

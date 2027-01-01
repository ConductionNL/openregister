<?php

/**
 * The minimum soft-delete retention while the instance holds government records
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-government-records-enforce-minimum-retention
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * Refuse an `objectDeleteRetention` under ten years while any schema declares
 * `x-openregister-archival`, the one definition of a legally retained
 * (government) record ({@see Schema::hasArchivalAnnotation()}). The Archiefwet
 * 1995 sets that floor; a shorter window would let the purge remove a deleted
 * government record before its retention ran out.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-government-records-enforce-minimum-retention
 */
class GovernmentRetentionFloor {
	/**
	 * Ten calendar years at their longest (3,653 days, three of them leap days), in milliseconds, the unit
	 * `objectDeleteRetention` is stored in.
	 */
	public const MINIMUM_MILLISECONDS = 315619200000;

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemaMapper Finds the schemas that carry the archival annotation, across organisations.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
	) {
	}//end __construct()

	/**
	 * Throw when the new retention is under the floor and a government record exists.
	 *
	 * @param mixed $retention The value about to be stored, in milliseconds; a value that is not a number counts as under the floor.
	 *
	 * @return void
	 *
	 * @throws RetentionBelowGovernmentFloorException When the value is under ten years or not a number and an archival schema exists.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-government-records-enforce-minimum-retention
	 */
	public function check(mixed $retention): void {
		if (is_numeric($retention) === true && (int) $retention >= self::MINIMUM_MILLISECONDS) {
			return;
		}

		if ($this->holdsGovernmentRecords() === false) {
			return;
		}

		$floor = self::MINIMUM_MILLISECONDS;
		throw new RetentionBelowGovernmentFloorException(
			"objectDeleteRetention must be at least ten years ($floor ms) while a schema declares x-openregister-archival (Archiefwet 1995)."
		);
	}//end check()

	/**
	 * Whether any schema on the instance declares x-openregister-archival.
	 *
	 * @return bool
	 */
	private function holdsGovernmentRecords(): bool {
		$mentioned = $this->schemaMapper->findAllWithConfigurationKey(key: 'x-openregister-archival', _multitenancy: false);
		foreach ($mentioned as $schema) {
			if ($schema->hasArchivalAnnotation() === true) {
				return true;
			}
		}

		return false;
	}//end holdsGovernmentRecords()
}//end class

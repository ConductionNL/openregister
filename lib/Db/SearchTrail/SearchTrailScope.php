<?php

/**
 * SearchTrailScope: the register and schema a search's `@self` filter names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\SearchTrail
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SearchTrail;

use OCA\OpenRegister\Db\SearchTrail;

/**
 * Records the register and schema of a search on its trail.
 */
final class SearchTrailScope {
	/**
	 * Record the register and schema an `@self` filter names, as an id when numeric and as a uuid when a string.
	 *
	 * A numeric string is recorded both ways. The trail is fresh, so a
	 * reference that is neither leaves its fields untouched.
	 *
	 * @param SearchTrail $searchTrail     The trail being built.
	 * @param mixed       $metadataFilters The `@self` filter.
	 *
	 * @return void
	 */
	public function record(SearchTrail $searchTrail, mixed $metadataFilters): void {
		$register = ($metadataFilters['register'] ?? null);
		if ($register !== null) {
			$searchTrail->setRegister($this->numericReference(reference: $register));
			$searchTrail->setRegisterUuid($this->stringReference(reference: $register));
		}

		$schema = ($metadataFilters['schema'] ?? null);
		if ($schema !== null) {
			$searchTrail->setSchema($this->numericReference(reference: $schema));
			$searchTrail->setSchemaUuid($this->stringReference(reference: $schema));
		}
	}//end record()

	/**
	 * A reference as an integer id, or null when it is not numeric.
	 *
	 * @param mixed $reference The reference.
	 *
	 * @return int|null
	 */
	private function numericReference(mixed $reference): ?int {
		if (is_numeric($reference) === true) {
			return (int)$reference;
		}

		return null;
	}//end numericReference()

	/**
	 * A reference as a uuid string, or null when it is not a string.
	 *
	 * @param mixed $reference The reference.
	 *
	 * @return string|null
	 */
	private function stringReference(mixed $reference): ?string {
		if (is_string($reference) === true) {
			return $reference;
		}

		return null;
	}//end stringReference()
}//end class

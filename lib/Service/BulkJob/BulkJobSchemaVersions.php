<?php

/**
 * OpenRegister Bulk Job Schema Versions
 *
 * The schema versions of a bulk job's selection: the version each object
 * records, the count per version, and a readable list of them for the
 * homogeneity guard's refusal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BulkJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BulkJob;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Reads and counts the schema versions of a selection.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
final class BulkJobSchemaVersions {

	/**
	 * The schema version an object carries, if it records one.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return string|null The schema version.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function of(ObjectEntity $object): ?string {
		// The getter resolves through Entity::__call, and the @method
		// annotation on ObjectEntity is what makes it visible to static
		// analysis. Reading the version off jsonSerialize() does NOT work:
		// that method omits the field entirely, so every member came back
		// unversioned and the homogeneity guard never fired.
		$version = $object->getSchemaVersion();

		if (is_string($version) === false || $version === '') {
			return null;
		}

		return $version;
	}//end of()

	/**
	 * Count the objects per schema version, sorted by version.
	 *
	 * @param ObjectEntity[] $objects The resolved selection
	 *
	 * @return array<string, int> Object count keyed by version ('unversioned' for none)
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function counts(array $objects): array {
		$versions = [];
		foreach ($objects as $object) {
			$version = ($this->of(object: $object) ?? 'unversioned');
			$versions[$version] = (($versions[$version] ?? 0) + 1);
		}

		ksort($versions);

		return $versions;
	}//end counts()

	/**
	 * Name each version with its count, e.g. "1.0.0 (3), 2.0.0 (1)".
	 *
	 * @param array<string, int> $versions Object count keyed by version
	 *
	 * @return string The readable list
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function describe(array $versions): string {
		$named = [];
		foreach ($versions as $version => $count) {
			$named[] = $version.' ('.$count.')';
		}

		return implode(', ', $named);
	}//end describe()
}//end class

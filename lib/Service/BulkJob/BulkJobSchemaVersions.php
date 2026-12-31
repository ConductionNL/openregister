<?php

/**
 * OpenRegister bulk job schema versions
 *
 * Reads the schema version of the objects a bulk job selected and refuses a
 * selection that spans more than one version when the action asks for it.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BulkJob;

use OCA\OpenRegister\BulkAction\BulkActionInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\BulkJobRefusedException;

/**
 * The schema versions of a bulk job's selection.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
final class BulkJobSchemaVersions {

	/**
	 * Refuse a selection that spans more than one schema version.
	 *
	 * @param BulkActionInterface $action The action, which declares its guards.
	 * @param array<string, ObjectEntity> $objects The hydrated selection.
	 *
	 * @return void
	 *
	 * @throws BulkJobRefusedException When the guard refuses the selection.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function assertGuards(BulkActionInterface $action, array $objects): void {
		if (in_array(BulkActionInterface::GUARD_HOMOGENEITY, $action->getGuards(), true) === false) {
			return;
		}

		$versions = $this->versionCounts(objects: $objects);
		if (count($versions) < 2) {
			return;
		}

		throw new BulkJobRefusedException(
			message: 'The action '.$action->getId().' refuses a selection spanning more than one schema version. '
				.'This selection holds '.$this->describeVersions(versions: $versions).'.',
			reason: 'homogeneity',
			details: ['versions' => $versions]
		);
	}//end assertGuards()

	/**
	 * Count the objects per schema version, sorted by version.
	 *
	 * @param ObjectEntity[] $objects The resolved selection
	 *
	 * @return array<string, int> Object count keyed by version ('unversioned' for none)
	 */
	private function versionCounts(array $objects): array {
		$versions = [];
		foreach ($objects as $object) {
			$version = ($this->versionOf(object: $object) ?? 'unversioned');
			$versions[$version] = (($versions[$version] ?? 0) + 1);
		}

		ksort($versions);

		return $versions;
	}//end versionCounts()

	/**
	 * Name each version with its count, e.g. "1.0.0 (3), 2.0.0 (1)".
	 *
	 * @param array<string, int> $versions Object count keyed by version
	 *
	 * @return string The readable list
	 */
	private function describeVersions(array $versions): string {
		$named = [];
		foreach ($versions as $version => $count) {
			$named[] = $version.' ('.$count.')';
		}

		return implode(', ', $named);
	}//end describeVersions()

	/**
	 * The schema version an object carries, if it records one.
	 *
	 * @param ObjectEntity|null $object The object, or null when it is unreadable.
	 *
	 * @return string|null The schema version, null for no object or none recorded.
	 */
	public function versionOf(ObjectEntity|null $object): ?string {
		if ($object === null) {
			return null;
		}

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
	}//end versionOf()
}//end class

<?php

/**
 * OpenRegister retired-schema teardown lines
 *
 * The console lines the prune-retired-schemas command prints for a finished teardown.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

/**
 * The report lines of a finished retired-schema teardown.
 *
 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
 */
final class RetiredSchemaTeardownLines {
	/**
	 * The line reporting a completed teardown.
	 *
	 * @param array<string, mixed> $result     The teardown result.
	 * @param string               $forcedNote The note marking protected records, read before the teardown.
	 *
	 * @return string The line.
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
	 */
	public function deleted(array $result, string $forcedNote): string {
		$tableDropped = 'no';
		if ($result['tableDropped'] === true) {
			$tableDropped = 'yes';
		}

		return sprintf(
			'  <info>DELETED (objects removed=%d, table dropped=%s)</info>%s',
			(int)$result['deletedCount'],
			$tableDropped,
			$forcedNote
		);
	}//end deleted()

	/**
	 * The line reporting that the guard's count and the teardown's count disagree, if they do.
	 *
	 * @param array<string, mixed> $result      The teardown result.
	 * @param int                  $objectCount The count the guard checked.
	 *
	 * @return string|null The line, or null when the counts agree.
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
	 */
	public function countMismatch(array $result, int $objectCount): ?string {
		if ((int)$result['deletedCount'] === $objectCount) {
			return null;
		}

		return sprintf(
			'  <error>COUNT MISMATCH: the guard saw %d object(s), the delete removed %d. '
			. 'The guard was wrong about what it was protecting.</error>',
			$objectCount,
			(int)$result['deletedCount']
		);
	}//end countMismatch()
}//end class

<?php

/**
 * ExportSelectionTarget: one export-selection job's file and the name it is written under.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category  BulkAction
 * @package   OCA\OpenRegister\BulkAction
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BulkAction;

use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Export\ProfileProjection;
use OCP\Lock\LockedException;
use RuntimeException;

/**
 * The actor's export file together with the job's file name: the profile a row is projected with is named
 * after the file, and the row is written to it.
 *
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
 */
final class ExportSelectionTarget {

	/**
	 * The file of one actor, under one name.
	 *
	 * @param ExportSelectionFile $file     The actor's export file.
	 * @param string              $filename The job's file, with its extension.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	public function __construct(
		private readonly ExportSelectionFile $file,
		public readonly string $filename,
	) {
	}//end __construct()

	/**
	 * The user whose Files hold the export.
	 *
	 * @return string The actor's user id.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	public function owner(): string {
		return $this->file->owner();
	}//end owner()

	/**
	 * The projection a row is written with: an unsaved profile named after the file, whose columns are the uuid
	 * and the schema's properties, values as stored.
	 *
	 * @param Schema|null $schema The object's schema.
	 *
	 * @return ProfileProjection The projection over the never-persisted profile.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	public function projectionFor(?Schema $schema): ProfileProjection {
		$fields = ['@self.uuid'];
		foreach (array_keys($schema?->getProperties() ?? []) as $property) {
			$fields[] = (string) $property;
		}

		$profile = new ExportProfile();
		$profile->setName(substr($this->filename, 0, -4));
		$profile->setFields(json_encode($fields));
		$profile->setValueMode(ExportProfile::MODE_STORED);

		return new ProfileProjection(profile: $profile, schema: $schema);
	}//end projectionFor()

	/**
	 * Create the file under its opening when it is not there yet, then append the row.
	 *
	 * @param string $opening The header the file starts with.
	 * @param string $line    The CSV line.
	 *
	 * @return void
	 *
	 * @throws LockedException  When the file stays locked through every attempt.
	 * @throws RuntimeException When the export folder or the file is not what it should be.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	public function writeRow(string $opening, string $line): void {
		$this->file->open(filename: $this->filename, opening: $opening)->appendWhenUnlocked(filename: $this->filename, line: $line);
	}//end writeRow()
}//end class

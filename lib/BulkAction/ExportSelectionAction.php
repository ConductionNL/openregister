<?php

/**
 * ExportSelectionAction: the Tables page's export, as a bulk job.
 *
 * The Tables page exports what the user selected, or every record the
 * current filter matches, without a request that has to finish before the
 * browser gives up. The bulk job already pages through a selection or a query
 * on Nextcloud's background jobs, so this action only writes one row: it
 * appends the object to the job's CSV file in the actor's Files, under
 * `Exports/`. The page names the file when it creates the job (`fileName`),
 * so every row of one job lands in one file.
 *
 * The columns are the schema's own properties in their declared order, after
 * the record's uuid. The export right of the schema is checked per row, as
 * the whole-set extract does.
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

use InvalidArgumentException;
use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Export\ExportProfileWriterInterface;
use OCA\OpenRegister\Service\Export\ExportRightService;
use OCA\OpenRegister\Service\Export\ProfileProjection;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\Lock\LockedException;
use RuntimeException;
use Throwable;

/**
 * Export a selection or a filtered set into one CSV file per job.
 *
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
 */
class ExportSelectionAction implements SelectionExportActionInterface {

	/**
	 * The action id.
	 *
	 * @var string
	 */
	public const ID = 'openregister:export-selection';

	/**
	 * The folder the file is written into, under the actor's Files.
	 *
	 * @var string
	 */
	public const FOLDER = 'Exports';

	/**
	 * What a file name may hold: letters, digits, dash and underscore.
	 *
	 * @var string
	 */
	private const FILE_NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_-]{0,99}$/D';

	/**
	 * How often a row tries again while someone reads the file (it is then locked).
	 *
	 * @var integer
	 */
	private const LOCK_ATTEMPTS = 20;

	/**
	 * The pause between two of those attempts, in microseconds.
	 *
	 * @var integer
	 */
	private const LOCK_PAUSE_US = 250000;

	/**
	 * Wire the collaborators.
	 *
	 * @param ExportProfileWriterInterface $writer       Projection and CSV lines.
	 * @param ExportRightService           $rightService The export verb.
	 * @param SchemaMapperInterface        $schemaMapper Schema lookups for the columns.
	 * @param IRootFolder                  $rootFolder   The actor's Files folder.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ExportProfileWriterInterface $writer,
		private readonly ExportRightService $rightService,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly IRootFolder $rootFolder,
	) {
	}//end __construct()

	/**
	 * The action's stable id.
	 *
	 * @return string The action id.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	#[\Override]
	public function getId(): string {
		return self::ID;
	}//end getId()

	/**
	 * The label an operator reads.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	#[\Override]
	public function getLabel(): string {
		return 'Export';
	}//end getLabel()

	/**
	 * One sentence saying what the action does.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	#[\Override]
	public function getDescription(): string {
		return 'Writes the selected records to one CSV file in your Files, under Exports.';
	}//end getDescription()

	/**
	 * An export reads, it changes nothing, so it needs no reason.
	 *
	 * @return bool False.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	#[\Override]
	public function requiresJustification(): bool {
		return false;
	}//end requiresJustification()

	/**
	 * No guards: the columns follow each row's own schema.
	 *
	 * @return array<int, string> No guards.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	#[\Override]
	public function getGuards(): array {
		return [];
	}//end getGuards()

	/**
	 * Check the parameters before a job is created.
	 *
	 * @param array<string, mixed> $parameters The parameters the caller sent.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When no usable file name is given.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	#[\Override]
	public function validateParameters(array $parameters): void {
		$this->fileNameOf(parameters: $parameters);
	}//end validateParameters()

	/**
	 * Write one object into the job's file, or say why it was not written.
	 *
	 * @param BulkStep $step The member, the job's parameters, rehearsal or commit, and the actor.
	 *
	 * @return BulkActionResult What happened, or what would happen.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BulkActionResult's named
	 *     constructors are its only constructor.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	#[\Override]
	public function apply(BulkStep $step): BulkActionResult {
		if ($step->actor === null) {
			return BulkActionResult::refused('not-authenticated');
		}

		try {
			$filename = $this->fileNameOf(parameters: $step->parameters) . '.csv';
		} catch (InvalidArgumentException $e) {
			return BulkActionResult::failed($e->getMessage());
		}

		return $this->exportAs(step: $step, actor: $step->actor, filename: $filename);
	}//end apply()

	/**
	 * Write the row as this actor into the checked file, or say why it was not written.
	 *
	 * @param BulkStep $step     The member, rehearsal or commit.
	 * @param IUser    $actor    The user the job runs as.
	 * @param string   $filename The job's file, with its extension.
	 *
	 * @return BulkActionResult What happened, or what would happen.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BulkActionResult's named
	 *     constructors are its only constructor.
	 */
	private function exportAs(BulkStep $step, IUser $actor, string $filename): BulkActionResult {
		$schema  = $this->schemaFor(schemaId: $step->object->getSchema());
		$refusal = $this->rightService->refusalForUid(schema: $schema, userId: $actor->getUID(), object: $step->object);
		if ($refusal !== null) {
			return BulkActionResult::refused($refusal->getRule());
		}

		$profile = $this->profileFor(schema: $schema, filename: $filename);
		$line = $this->writer->csvLineFor(
			projection: new ProfileProjection(profile: $profile, schema: $schema),
			object: $step->object
		);
		if ($line === '') {
			return BulkActionResult::skipped('The record has no fields to export.');
		}

		if ($step->commit === false) {
			return BulkActionResult::applied('Would be written to ' . self::FOLDER . '/' . $filename);
		}

		try {
			$this->appendWhenUnlocked(profile: $profile, actor: $actor, filename: $filename, line: $line);
		} catch (Throwable $e) {
			return BulkActionResult::failed('The row could not be written: ' . $e->getMessage());
		}

		return BulkActionResult::applied('Written to ' . self::FOLDER . '/' . $filename);
	}//end exportAs()

	/**
	 * The file name the job's parameters carry, checked.
	 *
	 * @param array<string, mixed> $parameters The job's parameters.
	 *
	 * @return string The file name without extension.
	 *
	 * @throws InvalidArgumentException When it is missing or holds anything but letters, digits, dash and underscore.
	 */
	private function fileNameOf(array $parameters): string {
		$name = ($parameters['fileName'] ?? null);
		if (is_string($name) === false || preg_match(self::FILE_NAME_PATTERN, $name) !== 1) {
			throw new InvalidArgumentException(
				'The action ' . self::ID . ' needs a fileName of letters, digits, dashes and underscores (at most 100).'
			);
		}

		return $name;
	}//end fileNameOf()

	/**
	 * The schema with this id, read without RBAC or multitenancy, or null.
	 *
	 * @param string|null $schemaId The object's schema.
	 *
	 * @return Schema|null The schema, or null when there is none or it cannot be read.
	 */
	private function schemaFor(?string $schemaId): ?Schema {
		if (is_numeric($schemaId) === false) {
			return null;
		}

		try {
			return $this->schemaMapper->find((int)$schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end schemaFor()

	/**
	 * An unsaved profile whose columns are the uuid and the schema's properties.
	 *
	 * @param Schema|null $schema   The object's schema.
	 * @param string      $filename The job's file.
	 *
	 * @return ExportProfile The profile, never persisted.
	 */
	private function profileFor(?Schema $schema, string $filename): ExportProfile {
		$fields = ['@self.uuid'];
		foreach (array_keys($schema?->getProperties() ?? []) as $property) {
			$fields[] = (string)$property;
		}

		$profile = new ExportProfile();
		$profile->setName(substr($filename, 0, -4));
		$profile->setFields(json_encode($fields));
		$profile->setValueMode(ExportProfile::MODE_STORED);

		return $profile;
	}//end profileFor()

	/**
	 * Append the line, waiting while the file is locked: a user (or a client)
	 * reading the file while the job fills it holds a lock, and the row should
	 * not fail for that.
	 *
	 * @param ExportProfile $profile  The profile.
	 * @param IUser         $actor    The user the job runs as.
	 * @param string        $filename The job's file.
	 * @param string        $line     The CSV line, newline terminated.
	 *
	 * @return void
	 *
	 * @throws LockedException When the file stays locked through every attempt.
	 */
	private function appendWhenUnlocked(ExportProfile $profile, IUser $actor, string $filename, string $line): void {
		$failed = 0;
		while (true) {
			try {
				$this->append(profile: $profile, actor: $actor, filename: $filename, line: $line);
				return;
			} catch (LockedException $e) {
				$failed++;
				if ($failed >= self::LOCK_ATTEMPTS) {
					throw $e;
				}

				usleep(self::LOCK_PAUSE_US);
			}
		}
	}//end appendWhenUnlocked()

	/**
	 * Append one line to the job's file, creating it with its opening lines first.
	 *
	 * @param ExportProfile $profile  The profile.
	 * @param IUser         $actor    The user the job runs as.
	 * @param string        $filename The job's file.
	 * @param string        $line     The CSV line, newline terminated.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the export folder or the file is not what it should be.
	 * @throws LockedException  When someone else holds the file (a reader, a sync client).
	 */
	private function append(ExportProfile $profile, IUser $actor, string $filename, string $line): void {
		$folder = $this->exportFolder(actor: $actor);
		if ($folder->nodeExists(path: $filename) === false) {
			$folder->newFile(path: $filename, content: $this->writer->csvOpeningFor(profile: $profile));
		}

		$file = $folder->get(path: $filename);
		$handle = false;
		if ($file instanceof File === true) {
			$handle = $file->fopen('a');
		}

		if (is_resource($handle) === false) {
			throw new RuntimeException('The file ' . $filename . ' could not be opened for writing.');
		}

		fwrite($handle, $line);
		fclose($handle);
	}//end append()

	/**
	 * The actor's export folder, created when it is missing.
	 *
	 * @param IUser $actor The user the job runs as.
	 *
	 * @return Folder
	 *
	 * @throws RuntimeException When the export path is there but is not a folder.
	 */
	private function exportFolder(IUser $actor): Folder {
		$userFolder = $this->rootFolder->getUserFolder(userId: $actor->getUID());
		if ($userFolder->nodeExists(path: self::FOLDER) === false) {
			$userFolder->newFolder(path: self::FOLDER);
		}

		$folder = $userFolder->get(path: self::FOLDER);
		if ($folder instanceof Folder === false) {
			throw new RuntimeException('The path ' . self::FOLDER . ' in your files is not a folder.');
		}

		return $folder;
	}//end exportFolder()
}//end class

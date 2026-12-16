<?php

/**
 * ExportWholeSetAction — the datawarehouse extract, as a bulk act.
 *
 * A whole-set extract runs for minutes and touches every register. That is
 * exactly what the bulk action mechanism already specifies, down to the
 * progress counter, the skips and the per-row outcome, so this is a bulk
 * action rather than a second long-running export path (design D-5).
 *
 * ONE FILE PER SCHEMA, APPENDED ROW BY ROW. The engine hands an action one
 * object at a time, across batches, in separate background runs; an in-memory
 * buffer would be lost between them. So each row is appended to the file its
 * schema owns, opened in append mode and closed again. That is one file handle
 * per object and no rewrite of what is already written, which is the shape that
 * survives a hundred thousand rows.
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
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Processes\WholeSetExportActionInterface;
use OCA\OpenRegister\Service\Export\ExportRefusedException;
use OCA\OpenRegister\Service\Export\ExportRunFile;
use OCA\OpenRegister\Service\Export\ExportRunOrigin;
use OCP\Files\File;
use OCP\Files\Folder;
use RuntimeException;
use Throwable;
use OCA\OpenRegister\Service\Export\ProfileProjection;
use OCA\OpenRegister\Service\Export\ExportCompletion;
use OCA\OpenRegister\Service\Export\ExportRefusal;
use OCA\OpenRegister\Service\Export\ExportScope;

/**
 * The built-in whole-set export.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A row of the extract needs
 *     the profile, the schema, the writer, the verb, the trail and the owner's
 *     Files folder. Splitting the class would move the collaborators, not
 *     reduce them.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class ExportWholeSetAction implements WholeSetExportActionInterface {

	/**
	 * The action id.
	 *
	 * @var string
	 */
	public const ID = 'openregister:export-whole-set';

	/**
	 * The folder the extract writes into, under the actor's Files.
	 *
	 * @var string
	 */
	public const FOLDER = 'Exports';

	/**
	 * Wire the collaborators.
	 *
	 * @param WholeSetExportReads  $reads  The profile, the row's schema and the export verb.
	 * @param WholeSetExportWrites $writes The CSV writer, the audit trail, the actor's Files
	 *                                     folder and the export run the file is.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly WholeSetExportReads $reads,
		private readonly WholeSetExportWrites $writes,
	) {
	}//end __construct()

	/**
	 * The action's stable id.
	 *
	 * @return string The action id.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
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
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function getLabel(): string {
		return 'Export the whole set';
	}//end getLabel()

	/**
	 * One sentence saying what the action does.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function getDescription(): string {
		return 'Writes every selected object to a file per schema, in the field order the profile declares.';
	}//end getDescription()

	/**
	 * An extract reads, it does not change anything, so it needs no reason.
	 *
	 * @return bool False.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function requiresJustification(): bool {
		return false;
	}//end requiresJustification()

	/**
	 * The guards the engine enforces for this action.
	 *
	 * Deliberately none. Homogeneity refuses a selection spanning more than one
	 * schema version, which is exactly what a whole-set extract is made of.
	 *
	 * @return array<int, string> No guards.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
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
	 * @throws InvalidArgumentException When no whole-set profile is named.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function validateParameters(array $parameters): void {
		$profileId = ($parameters['profileId'] ?? null);
		if (is_numeric($profileId) === false) {
			throw new InvalidArgumentException(
				'The action ' . self::ID . ' needs a profileId naming the export profile to run.'
			);
		}

		$this->assertWholeSetProfile(profileId: (string)$profileId);
	}//end validateParameters()

	/**
	 * Refuse a profile id that names no profile, or a profile that is not whole-set.
	 *
	 * @param string $profileId The numeric profile id the caller sent.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the profile does not exist or is not a whole-set profile.
	 */
	private function assertWholeSetProfile(string $profileId): void {
		try {
			$profile = $this->reads->profiles->find(id: (int)$profileId);
		} catch (Throwable $e) {
			throw new InvalidArgumentException('Export profile ' . $profileId . ' does not exist.');
		}

		if ($profile->isWholeSet() === false) {
			throw new InvalidArgumentException(
				'Export profile ' . $profileId . ' is not a whole-set profile. '
				. 'A whole-set profile carries no filter and puts every register in scope.'
			);
		}
	}//end assertWholeSetProfile()

	/**
	 * Write one object into its schema's file, or say why it was not written.
	 *
	 * @param BulkStep $step The member, the job's parameters, rehearsal or commit, and the actor.
	 *
	 * @return BulkActionResult What happened, or what would happen.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BulkActionResult's named
	 *     constructors are its only constructor: the class is immutable and its
	 *     private __construct exists so an outcome cannot be built without
	 *     saying which of the four it is.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function apply(BulkStep $step): BulkActionResult {
		if ($step->actor === null) {
			return BulkActionResult::refused('not-authenticated');
		}

		try {
			$profile = $this->reads->profiles->find(id: (int)($step->parameters['profileId'] ?? 0));
		} catch (Throwable $e) {
			return BulkActionResult::failed('The export profile could not be read: ' . $e->getMessage());
		}

		// `ObjectEntity` holds the register and the schema as strings, and every
		// collaborator here counts them. Coerced once, at the boundary, rather
		// than at each of the six call sites.
		$run = new WholeSetExportRun(step: $step, profile: $profile, actor: $step->actor);
		$run->registerId = $this->identifier(value: $step->object->getRegister());
		$run->schemaId = $this->identifier(value: $step->object->getSchema());
		$run->schema = $this->schemaFor(schemaId: $run->schemaId);

		return $this->exportRow(run: $run);
	}//end apply()

	/**
	 * The schema with this id, read without RBAC or multitenancy, or null.
	 *
	 * @param int|null $schemaId The object's schema.
	 *
	 * @return Schema|null The schema, or null when there is none or it cannot be read.
	 */
	private function schemaFor(?int $schemaId): ?Schema {
		if ($schemaId === null) {
			return null;
		}

		try {
			return $this->reads->schemaMapper->find($schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end schemaFor()

	/**
	 * Check the export right, project the row, and rehearse or commit it.
	 *
	 * @param WholeSetExportRun $run The row's run.
	 *
	 * @return BulkActionResult What happened, or what would happen.
	 */
	private function exportRow(WholeSetExportRun $run): BulkActionResult {
		$refusal = $this->reads->rightService->refusalForUid(schema: $run->schema, userId: $run->actor->getUID(), object: $run->step->object);
		if ($refusal !== null) {
			return $this->refuse(run: $run, refusal: $refusal);
		}

		$line = $this->lineFor(run: $run);
		if ($line === '') {
			return BulkActionResult::skipped('The object carries none of the fields the profile declares.');
		}

		if ($run->step->commit === false) {
			return BulkActionResult::applied('Would be written to ' . $this->filenameFor(profile: $run->profile, schemaId: $run->schemaId));
		}

		return $this->commitRow(run: $run, line: $line);
	}//end exportRow()

	/**
	 * The row's CSV line: the object projected through the profile and its schema.
	 *
	 * @param WholeSetExportRun $run The row's run.
	 *
	 * @return string The CSV line, newline terminated, or empty when no declared field is set.
	 */
	private function lineFor(WholeSetExportRun $run): string {
		return $this->writes->writer->csvLineFor(
			projection: new ProfileProjection(profile: $run->profile, schema: $run->schema),
			object: $run->step->object
		);
	}//end lineFor()

	/**
	 * Audit a refused row and refuse it.
	 *
	 * @param WholeSetExportRun      $run     The row's run.
	 * @param ExportRefusedException $refusal Why the export right refuses.
	 *
	 * @return BulkActionResult The refusal, by its rule.
	 */
	private function refuse(WholeSetExportRun $run, ExportRefusedException $refusal): BulkActionResult {
		$this->writes->recorder->recordRefusal(
			refusal: new ExportRefusal(profile: ($run->profile->getName() ?? ''), rule: $refusal->getRule(), reason: $refusal->getMessage()),
			scope: new ExportScope(register: $run->registerId, schema: $run->schemaId, actorId: $run->actor->getUID())
		);

		return BulkActionResult::refused($refusal->getRule());
	}//end refuse()

	/**
	 * Append the row to its schema's file and audit it as completed.
	 *
	 * @param WholeSetExportRun $run  The row's run.
	 * @param string            $line The CSV line, newline terminated.
	 *
	 * @return BulkActionResult Applied, or failed when the row could not be written.
	 */
	private function commitRow(WholeSetExportRun $run, string $line): BulkActionResult {
		try {
			$this->append(run: $run, line: $line);
		} catch (Throwable $e) {
			return BulkActionResult::failed('The row could not be written: ' . $e->getMessage());
		}

		$this->recordCompleted(run: $run);

		return BulkActionResult::applied('Written to ' . $this->filenameFor(profile: $run->profile, schemaId: $run->schemaId));
	}//end commitRow()

	/**
	 * Audit one written row as a completed export.
	 *
	 * @param WholeSetExportRun $run The row's run.
	 *
	 * @return void
	 */
	private function recordCompleted(WholeSetExportRun $run): void {
		$this->writes->recorder->recordCompletion(
			completion: new ExportCompletion(
				profile: ($run->profile->getName() ?? ''),
				rowCount: 1,
				format: 'csv',
				valueMode: ($run->profile->getValueMode() ?? ExportProfile::MODE_STORED)
			),
			scope: new ExportScope(register: $run->registerId, schema: $run->schemaId, actorId: $run->actor->getUID())
		);
	}//end recordCompleted()

	/**
	 * A register or schema identifier as an int, or null when there is none.
	 *
	 * @param string|null $value The identifier the object carries.
	 *
	 * @return int|null The identifier.
	 */
	private function identifier(?string $value): ?int {
		if ($value === null || is_numeric($value) === false) {
			return null;
		}

		return (int)$value;
	}//end identifier()

	/**
	 * Append one line to the file this schema owns, creating it with its
	 * metadata line and header when it is not there yet.
	 *
	 * @param WholeSetExportRun $run  The row's run: its profile, schema and actor.
	 * @param string            $line The CSV line, newline terminated.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the export folder is not a folder, or the file is not a writable file.
	 * @throws \OCP\Files\NotPermittedException When the Files folder refuses the write.
	 */
	private function append(WholeSetExportRun $run, string $line): void {
		$filename = $this->filenameFor(profile: $run->profile, schemaId: $run->schemaId);
		$file     = $this->exportFile(run: $run, filename: $filename);

		// Append rather than rewrite. A whole-set extract rewriting the file it
		// has already written would be quadratic in the row count, which is the
		// one shape a datawarehouse extract cannot afford.
		$handle = $file->fopen('a');
		if (is_resource($handle) === false) {
			throw new RuntimeException('The file ' . $filename . ' could not be opened for writing.');
		}

		fwrite($handle, $line);
		fclose($handle);

		$this->recordRow(run: $run, file: $file);
	}//end append()

	/**
	 * The user's export folder, created when it is not there yet.
	 *
	 * @param WholeSetExportRun $run The row's run: its actor.
	 *
	 * @return Folder The export folder.
	 *
	 * @throws RuntimeException When something that is not a folder sits at its path.
	 */
	private function exportFolder(WholeSetExportRun $run): Folder {
		$userFolder = $this->writes->rootFolder->getUserFolder(userId: $run->actor->getUID());
		if ($userFolder->nodeExists(path: self::FOLDER) === false) {
			$userFolder->newFolder(path: self::FOLDER);
		}

		$folder = $userFolder->get(path: self::FOLDER);
		if ($folder instanceof Folder === false) {
			// Something that is not a folder sits where the export folder should
			// be. Refusing is the only safe answer: the alternative is writing
			// rows into whatever it is.
			throw new RuntimeException(
				'The path ' . self::FOLDER . ' in this user\'s files is not a folder, so the extract has nowhere to go.'
			);
		}

		return $folder;
	}//end exportFolder()

	/**
	 * The schema's export file, created with its metadata line and header when new.
	 *
	 * @param WholeSetExportRun $run      The row's run: its profile and actor.
	 * @param string            $filename The schema's file name.
	 *
	 * @return File The export file.
	 *
	 * @throws RuntimeException When the export folder or the file is not what it should be.
	 */
	private function exportFile(WholeSetExportRun $run, string $filename): File {
		$folder = $this->exportFolder(run: $run);
		if ($folder->nodeExists(path: $filename) === false) {
			$folder->newFile(path: $filename, content: $this->writes->writer->csvOpeningFor(profile: $run->profile));
		}

		// A target that is not a file, or cannot be opened, fails the row: a
		// silent return would report a row as written that the extract lacks.
		$file = $folder->get(path: $filename);
		if ($file instanceof File === false) {
			throw new RuntimeException('The path ' . self::FOLDER . '/' . $filename . ' is not a file.');
		}

		return $file;
	}//end exportFile()

	/**
	 * Grow the export run this file is, opening it on the file's first row.
	 *
	 * Keyed on the file id, so one file is one run however many rows the job
	 * appends. A run that cannot be recorded does not fail the row: the row is
	 * already in the file, and failing it would make the job retry a write
	 * that happened.
	 *
	 * @param WholeSetExportRun $run  The row's run: its profile, schema and actor.
	 * @param File              $file The file the row went into.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-produced-export-is-recorded-as-a-run
	 */
	private function recordRow(WholeSetExportRun $run, File $file): void {
		if ($this->writes->runs === null) {
			return;
		}

		try {
			$this->writes->runs->recordAppended(
				origin: new ExportRunOrigin(source: 'whole-set', actor: $run->actor->getUID(), profile: $run->profile->getName()),
				format: 'csv',
				file: $this->runFile(run: $run, file: $file),
				retentionSeconds: $run->profile->getRetentionSeconds()
			);
		} catch (Throwable $e) {
			unset($e);
		}
	}//end recordRow()

	/**
	 * The file a row went into, as the export run records it.
	 *
	 * @param WholeSetExportRun $run  The row's run: its profile and schema name the file.
	 * @param File              $file The file the row went into.
	 *
	 * @return ExportRunFile The file's name, id and path.
	 */
	private function runFile(WholeSetExportRun $run, File $file): ExportRunFile {
		return new ExportRunFile(
			filename: $this->filenameFor(profile: $run->profile, schemaId: $run->schemaId),
			fileId: (int)$file->getId(),
			filePath: $file->getPath()
		);
	}//end runFile()

	/**
	 * The file one schema's rows go into.
	 *
	 * @param ExportProfile $profile  The profile.
	 * @param int|null      $schemaId The object's schema.
	 *
	 * @return string The filename.
	 */
	private function filenameFor(ExportProfile $profile, ?int $schemaId): string {
		$slug = preg_replace('/[^a-z0-9]+/i', '-', (string)($profile->getName() ?? 'export'));
		$slug = trim((string)$slug, '-');
		if ($slug === '') {
			$slug = 'export';
		}

		return strtolower($slug) . '_schema-' . (string)($schemaId ?? 'unknown') . '.csv';
	}//end filenameFor()
}//end class

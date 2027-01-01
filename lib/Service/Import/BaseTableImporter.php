<?php

/**
 * BaseTableImporter: previews and commits one table of a whole-base import and reports its outcome.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\IUser;

/**
 * Imports one table of a whole-base import through the preview and the conflict policy.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
class BaseTableImporter {

	/**
	 * The property holding the row id in the source product; equals BaseImportRun::SOURCE_ID.
	 *
	 * @var string
	 */
	private const SOURCE_ID = 'sourceRowId';

	/**
	 * How many skipped attachments per table the report names; the count covers all of them.
	 *
	 * @var int
	 */
	private const FILE_SKIPS_REPORTED = 50;

	/**
	 * Previews and commits each table.
	 *
	 * @var ImportPreviewServiceInterface
	 */
	private readonly ImportPreviewServiceInterface $previews;

	/**
	 * Reads which object each row became.
	 *
	 * @var ImportPreviewRowMapperInterface
	 */
	private readonly ImportPreviewRowMapperInterface $rows;

	/**
	 * Constructor.
	 *
	 * @param BaseImportRunServices $services The writers holding the previews and the row mapper.
	 * @param BaseImportFiles|null  $files    Writes the base's attachments as files, or null where a test built the run without it.
	 */
	public function __construct(BaseImportRunServices $services, private readonly ?BaseImportFiles $files=null) {
		$this->previews = $services->writers->previews;
		$this->rows     = $services->writers->rows;
	}//end __construct()

	/**
	 * Preview and commit one table, and remember which object each row became.
	 *
	 * @param BaseTableStep $step The pass, the table, whether links into tables written later are written too,
	 *                            and the staged export read for the attachments its archive holds.
	 *
	 * @return array<string, mixed> The table's outcome.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function importTable(BaseTableStep $step): array {
		$preview = $this->commitTable(step: $step);
		[$created, $createdByRow] = $this->rememberRows(step: $step, preview: $preview);

		$passName = 'rows';
		if ($step->withDeferred === true) {
			$passName = 'links';
		}

		$outcome = ['table' => $step->table, 'pass' => $passName] + self::previewOutcome(preview: $preview);
		$outcome['createdUuids'] = $created;
		if ($step->withDeferred === true) {
			return $outcome;
		}

		return $outcome + $this->files(step: $step, uuids: $createdByRow);
	}//end importTable()

	/**
	 * The committed preview's id and counts, as entries of a table's outcome.
	 *
	 * @param ImportPreview $preview The committed preview.
	 *
	 * @return array<string, mixed>
	 */
	private static function previewOutcome(ImportPreview $preview): array {
		return [
			'preview' => $preview->getUuid(),
			'state'   => $preview->getState(),
			'created' => $preview->getToCreate(),
			'updated' => $preview->getToUpdate(),
			'skipped' => $preview->getToSkip(),
			'refused' => $preview->getToRefuse(),
			'applied' => $preview->getApplied(),
			'failed'  => $preview->getFailed(),
		];
	}//end previewOutcome()

	/**
	 * Write one table's rows to a temp file, then preview and commit it.
	 *
	 * @param BaseTableStep $step The pass, the table and whether links into tables written later are written too.
	 *
	 * @return ImportPreview The committed preview.
	 *
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) Best-effort temp-file cleanup; a missing file must not fail it.
	 */
	private function commitTable(BaseTableStep $step): ImportPreview {
		$file = (string) tempnam(sys_get_temp_dir(), 'base-table');
		file_put_contents($file, json_encode($step->pass->rowsOf(table: $step->table, withDeferred: $step->withDeferred), JSON_THROW_ON_ERROR));

		try {
			$preview = $this->previewAndCommit(params: self::previewParams(step: $step, file: $file), user: $step->pass->user);
		} finally {
			@unlink($file);
		}

		return $preview;
	}//end commitTable()

	/**
	 * The preview parameters of one table's rows file.
	 *
	 * @param BaseTableStep $step The pass and the table.
	 * @param string        $file The temp file holding the table's rows as JSON.
	 *
	 * @return array<string, mixed>
	 */
	private static function previewParams(BaseTableStep $step, string $file): array {
		return [
			'register'   => $step->pass->registerId,
			'schema'     => $step->pass->schemaIds[$step->table],
			'filePath'   => $file,
			'sourceName' => $step->table.'.json',
			'format'     => SourceRowReader::FORMAT_JSON,
			'policy'     => $step->pass->policy,
			'matchKey'   => [self::SOURCE_ID],
		];
	}//end previewParams()

	/**
	 * Create, run and commit a preview.
	 *
	 * @param array<string, mixed> $params The preview parameters.
	 * @param IUser|null           $user   The actor.
	 *
	 * @return ImportPreview The committed preview.
	 */
	private function previewAndCommit(array $params, ?IUser $user): ImportPreview {
		$preview = $this->previews->createPreview(params: $params, currentUser: $user);
		$preview = $this->previews->runPreview(preview: $preview);

		return $this->previews->commit(
			preview: $preview,
			commit: new ImportCommit(sourceHash: $preview->getSourceHash(), currentUser: $user)
		);
	}//end previewAndCommit()

	/**
	 * Remember which object each committed row became, and collect what this pass created.
	 *
	 * @param BaseTableStep $step    The pass and the table; the links pass creates nothing a rollback removes.
	 * @param ImportPreview $preview The committed preview.
	 *
	 * @return array{0: list<string>, 1: array<string, string>} The created uuids, and the same by source row id.
	 */
	private function rememberRows(BaseTableStep $step, ImportPreview $preview): array {
		$created      = [];
		$createdByRow = [];
		foreach ($this->rows->findByPreview((int) $preview->getId(), new ListQuery(limit: ListQuery::UNBOUNDED)) as $row) {
			$uuid = $this->rememberRow(step: $step, row: $row);

			// What this import created is what a rollback removes; updated objects are left alone.
			if ($step->withDeferred === false && $row->getDecision() === ImportPreviewRow::DECISION_CREATE && $uuid !== null) {
				$created[] = $uuid;
				$createdByRow[(string) (((array) $row->getPayload())[self::SOURCE_ID] ?? '')] = $uuid;
			}
		}

		return [$created, $createdByRow];
	}//end rememberRows()

	/**
	 * Remember which object one committed row became, when it names its source row.
	 *
	 * @param BaseTableStep    $step The pass and the table.
	 * @param ImportPreviewRow $row  The committed row.
	 *
	 * @return string|null The object's uuid, or null when the row names none.
	 */
	private function rememberRow(BaseTableStep $step, ImportPreviewRow $row): ?string {
		$payload = (array) $row->getPayload();
		$uuid    = ($row->getTargetUuid() ?? ($payload['@self']['id'] ?? null));
		if (is_string($uuid) === false) {
			return null;
		}

		if (isset($payload[self::SOURCE_ID]) === true) {
			$step->pass->remember(table: $step->table, rows: [(string) $payload[self::SOURCE_ID] => $uuid]);
		}

		return $uuid;
	}//end rememberRow()

	/**
	 * Write a table's attachments onto the objects its rows became, and report what happened.
	 *
	 * The bulk write stores no file, so a created row's attachments are written here.
	 *
	 * @param BaseTableStep         $step  The table and the staged export.
	 * @param array<string, string> $uuids The uuid of each created object by source row id.
	 *
	 * @return array<string, mixed> The files entries of the table's outcome, or nothing when the table has no attachments.
	 */
	private function files(BaseTableStep $step, array $uuids): array {
		$source = $step->source();
		if ($this->files === null || $source === null || BaseAttachments::declaredIn(table: $source)['count'] === 0) {
			return [];
		}

		$files  = $this->files->attach(table: $source, uuids: $uuids, exportPath: $step->path);
		$tooBig = array_filter($files['skipped'], static fn (array $skip): bool => $skip['reason'] === BaseImportFiles::TOO_LARGE);

		return [
			'files'         => $files['files'],
			'fileBytes'     => $files['bytes'],
			'filesSkipped'  => count($files['skipped']),
			'filesTooLarge' => count($tooBig),
			'fileSkips'     => array_slice($files['skipped'], 0, self::FILE_SKIPS_REPORTED),
		];
	}//end files()
}//end class

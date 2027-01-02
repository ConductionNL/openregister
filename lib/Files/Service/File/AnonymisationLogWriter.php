<?php

/**
 * AnonymisationLogWriter
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use DateTime;
use OCA\OpenRegister\Files\Db\AnonymisationLog;
use OCA\OpenRegister\Service\Anonymisation\PipelineSteps;
use OCA\OpenRegister\Service\File\ImageRedactionService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes the per-run anonymisation log row of the document processing handler.
 *
 * The row is best-effort: the file is already written when it is persisted, so
 * a database failure is logged (without personal data) and swallowed.
 *
 * @spec openspec/specs/office-document-sanitization/spec.md
 */
final class AnonymisationLogWriter {
	/**
	 * Bundle the collaborators.
	 *
	 * @param DocumentRedactionServices $redaction The log mapper, detector record and sanitiser.
	 * @param LoggerInterface           $logger    Logger for the swallowed failures.
	 */
	public function __construct(
		private readonly DocumentRedactionServices $redaction,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Persist a per-run anonymisation log row.
	 *
	 * Best-effort: a DB-side failure is logged (PII-free) and swallowed. The row
	 * carries the JSON-serialised sanitisation report when an Office document was
	 * sanitised; non-Office runs leave `sanitization = null` (spec invariant).
	 *
	 * @param AnonymisationRunRecord $run What the run puts on its row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	public function persist(AnonymisationRunRecord $run): void {
		if ($this->redaction->records->anonymisationLogs === null) {
			return;
		}

		$entity = $this->buildRow(run: $run);

		try {
			$this->redaction->records->anonymisationLogs->insert(entity: $entity);
		} catch (Throwable $e) {
			$this->logger->warning(
				'DocumentProcessingHandler: AnonymisationLog persistence failed',
				['fileId' => $entity->getFileId(), 'error' => $e->getMessage()]
			);
		}
	}//end persist()

	/**
	 * Build the log row of a run.
	 *
	 * @param AnonymisationRunRecord $run What the run puts on its row.
	 *
	 * @return AnonymisationLog The unsaved row.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function buildRow(AnonymisationRunRecord $run): AnonymisationLog {
		$entity = new AnonymisationLog();
		$entity->setFileId($run->fileId);
		$entity->setMimeType($run->mimeType);
		$entity->setEngine($this->resolveEngineName(mimeType: $run->mimeType));
		$entity->setStatus(AnonymisationLog::STATUS_SUCCESS);
		$entity->setReplacements($run->replacements);
		$this->setDiagnostics(entity: $entity, run: $run);
		$this->setRunRecords(entity: $entity, run: $run);
		$entity->setCreated(new DateTime());

		return $entity;
	}//end buildRow()

	/**
	 * Put the run's verdict and redaction profile, as JSON, on its log row.
	 *
	 * @param AnonymisationLog       $entity The log row.
	 * @param AnonymisationRunRecord $run    The run, with its profile and verdict if any.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/redaction-policy/spec.md#REQ-RPD-006
	 */
	private function setRunRecords(AnonymisationLog $entity, AnonymisationRunRecord $run): void {
		if ($run->profile !== null) {
			$encodedProfile = json_encode(array_diff_key($run->profile, ['maskForms' => true]));
			if (is_string($encodedProfile) === true) {
				$entity->setProfile($encodedProfile);
			}
		}

		if ($run->verification !== null) {
			$encodedVerification = json_encode($run->verification);
			if (is_string($encodedVerification) === true) {
				$entity->setVerification($encodedVerification);
			}
		}
	}//end setRunRecords()

	/**
	 * Set on a log row every step's outcome, the detector that ran and the sanitisation report.
	 *
	 * @param AnonymisationLog       $entity The row.
	 * @param AnonymisationRunRecord $run    The run, with its MIME type, steps and report.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md
	 */
	private function setDiagnostics(AnonymisationLog $entity, AnonymisationRunRecord $run): void {
		// Every content-altering step: ran, skipped with the reason, or not-applicable (REQ-ADI-006).
		$steps = json_encode((new PipelineSteps())->outcomes(ran: $run->stepsRan, mimeType: $run->mimeType));
		if (is_string($steps) === true) {
			$entity->setSteps($steps);
		}

		$this->setDetector(entity: $entity);

		if ($run->sanitization === null) {
			return;
		}

		$encoded = json_encode($run->sanitization->jsonSerialize());
		if (is_string($encoded) === true) {
			$entity->setSanitization($encoded);
		}
	}//end setDiagnostics()

	/**
	 * Set on a log row the version record of the detection backend that ran (REQ-ADI-001).
	 *
	 * @param AnonymisationLog $entity The row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-detection-backend-reports-what-it-is-built-from-req-adi-001
	 */
	private function setDetector(AnonymisationLog $entity): void {
		$detector = $this->detectorRecord();
		if ($detector !== null) {
			$entity->setDetector($detector);
		}
	}//end setDetector()

	/**
	 * The version record of the detection backend in effect, as JSON, with the
	 * backend's name under `backend`.
	 *
	 * Best-effort like the row it goes on: without the backend state, without a
	 * record for the effective backend, or when reading the state fails, the run
	 * stores no record rather than failing (the file is already written).
	 *
	 * @return string|null The JSON record, or null.
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-detection-backend-reports-what-it-is-built-from-req-adi-001
	 */
	private function detectorRecord(): ?string {
		if ($this->redaction->records->detectors === null) {
			return null;
		}

		try {
			return $this->redaction->records->detectors->detectorRecord();
		} catch (Throwable $e) {
			$this->logger->warning(
				'DocumentProcessingHandler: detector version record unavailable',
				['error' => $e->getMessage()]
			);
			return null;
		}
	}//end detectorRecord()

	/**
	 * Resolve a stable engine label for the anonymisation log row.
	 *
	 * @param string $mimeType The MIME type of the source file (when known).
	 *
	 * @return string The engine class short name used for the run.
	 */
	private function resolveEngineName(string $mimeType): string {
		if ($this->redaction->sanitizer->isSanitizable($mimeType) === true) {
			return 'OfficeDocumentSanitizer';
		}

		if ($mimeType === 'application/pdf') {
			return 'PdfTextReplacer';
		}

		if (in_array($mimeType, ImageRedactionService::STANDALONE_TYPES, true) === true) {
			return 'ImageBurner';
		}

		return 'TextReplacer';
	}//end resolveEngineName()
}//end class

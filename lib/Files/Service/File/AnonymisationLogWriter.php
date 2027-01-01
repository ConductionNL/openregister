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
	 * @param int                     $fileId       The source file id (0 when absent) that keys the row.
	 * @param string                  $mimeType     The source MIME type, '' when unknown.
	 * @param int                     $replacements The number of substitutions applied, or of regions burned.
	 * @param AnonymisationRunRecords $run          The steps, sanitisation report, profile and verdict of the run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	public function persist(int $fileId, string $mimeType, int $replacements, AnonymisationRunRecords $run): void {
		if ($this->redaction->records->anonymisationLogs === null) {
			return;
		}

		$entity = $this->successEntity(fileId: $fileId, mimeType: $mimeType, replacements: $replacements);
		$this->setDiagnostics(entity: $entity, mimeType: $mimeType, stepsRan: $run->stepsRan, sanitization: $run->sanitization);
		$this->setRunRecords(entity: $entity, profile: $run->profile, verification: $run->verification);
		$entity->setCreated(new DateTime());

		$this->insertEntity(entity: $entity);
	}//end persist()

	/**
	 * A successful run's log row keyed by the file, with its engine and replacement count.
	 *
	 * @param int    $fileId       The source file id (0 when absent).
	 * @param string $mimeType     The source MIME type, '' when unknown.
	 * @param int    $replacements The number of substitutions applied, or of regions burned.
	 *
	 * @return AnonymisationLog The unsaved row.
	 */
	private function successEntity(int $fileId, string $mimeType, int $replacements): AnonymisationLog {
		$entity = new AnonymisationLog();
		$entity->setFileId($fileId);
		$entity->setMimeType($mimeType);
		$entity->setEngine($this->resolveEngineName(mimeType: $mimeType));
		$entity->setStatus(AnonymisationLog::STATUS_SUCCESS);
		$entity->setReplacements($replacements);

		return $entity;
	}//end successEntity()

	/**
	 * Insert the log row; a failure is logged and never fails the run.
	 *
	 * @param AnonymisationLog $entity The log row.
	 *
	 * @return void
	 */
	private function insertEntity(AnonymisationLog $entity): void {
		try {
			$this->redaction->records->anonymisationLogs->insert(entity: $entity);
		} catch (Throwable $e) {
			$this->logger->warning(
				'DocumentProcessingHandler: AnonymisationLog persistence failed',
				['fileId' => $entity->getFileId(), 'error' => $e->getMessage()]
			);
		}
	}//end insertEntity()

	/**
	 * Put the run's verdict and redaction profile, as JSON, on its log row.
	 *
	 * @param AnonymisationLog          $entity       The log row.
	 * @param array<string, mixed>|null $profile      The redaction profile of the run, if any.
	 * @param array<string, mixed>|null $verification The run's irreversibility verdict, if any.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/redaction-policy/spec.md#REQ-RPD-006
	 */
	private function setRunRecords(AnonymisationLog $entity, ?array $profile, ?array $verification): void {
		$profileJson = $this->jsonOrNull(value: $this->withoutMaskForms(profile: $profile));
		if ($profileJson !== null) {
			$entity->setProfile($profileJson);
		}

		$verificationJson = $this->jsonOrNull(value: $verification);
		if ($verificationJson !== null) {
			$entity->setVerification($verificationJson);
		}
	}//end setRunRecords()

	/**
	 * Encode a value as JSON, or null when it is null or cannot be encoded.
	 *
	 * @param mixed $value The value to encode.
	 *
	 * @return string|null The JSON text, or null.
	 */
	private function jsonOrNull(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		$encoded = json_encode($value);
		if (is_string($encoded) === false) {
			return null;
		}

		return $encoded;
	}//end jsonOrNull()

	/**
	 * The redaction profile without its mask forms, which are never stored.
	 *
	 * @param array<string, mixed>|null $profile The redaction profile of the run, if any.
	 *
	 * @return array<string, mixed>|null The profile to store, or null.
	 */
	private function withoutMaskForms(?array $profile): ?array {
		if ($profile === null) {
			return null;
		}

		return array_diff_key($profile, ['maskForms' => true]);
	}//end withoutMaskForms()

	/**
	 * Set on a log row every step's outcome, the detector that ran and the sanitisation report.
	 *
	 * @param AnonymisationLog        $entity       The row.
	 * @param string                  $mimeType     The logged MIME type.
	 * @param array<int, string>      $stepsRan     The content-altering steps that ran.
	 * @param SanitizationReport|null $sanitization The last sanitisation report, if any.
	 *
	 * @return void
	 */
	private function setDiagnostics(AnonymisationLog $entity, string $mimeType, array $stepsRan, ?SanitizationReport $sanitization): void {
		// Every content-altering step: ran, skipped with the reason, or not-applicable (REQ-ADI-006).
		$steps = $this->jsonOrNull(value: (new PipelineSteps())->outcomes(ran: $stepsRan, mimeType: $mimeType));
		if ($steps !== null) {
			$entity->setSteps($steps);
		}

		// The version record of the detection backend that ran (REQ-ADI-001).
		$detector = $this->detectorRecord();
		if ($detector !== null) {
			$entity->setDetector($detector);
		}

		$encoded = $this->jsonOrNull(value: $sanitization?->jsonSerialize());
		if ($encoded !== null) {
			$entity->setSanitization($encoded);
		}
	}//end setDiagnostics()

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

<?php

/**
 * Records an image detection run on the anonymisation log.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use DateTime;
use OCA\OpenRegister\Files\Db\AnonymisationLog;
use OCP\Files\File;


/**
 * Writes one anonymisation log row per detection run, so a run no detector looked at never reads as clean.
 *
 * Split out of ImageRedactionService so that class stays under the coupling bound.
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */
final class DetectionRunLog {

	/**
	 * Constructor.
	 *
	 * @param ImageRedactionRecords $records The anonymisation log mapper, when there is one.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function __construct(
		private readonly ImageRedactionRecords $records,
	) {
	}//end __construct()

	/**
	 * Record a detection run on the anonymisation log.
	 *
	 * The row's steps carry `image-detection` with every detector's status and
	 * `objectDetection`, so a run where no detector looked at the image reads as
	 * `not-run`, never as clean. A file that could not be detected is a failed run
	 * with the reason.
	 *
	 * @param File           $file      The file that was detected.
	 * @param ImageDetection $detection The outcome.
	 *
	 * @return ImageDetection The same outcome.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-region-detectors-plug-into-the-seam-and-an-absent-one-is-never-read-as-run-req-ais-002
	 */
	public function recordRun(File $file, ImageDetection $detection): ImageDetection {
		if ($this->records->bookkeeping?->runs === null) {
			return $detection;
		}

		$run = $this->detectionLog(file: $file, detection: $detection);
		$run->setSteps((string)json_encode(['image-detection' => $this->detectionStep(detection: $detection)]));
		$run->setCreated(new DateTime());
		$this->records->bookkeeping->runs->insert(entity: $run);

		return $detection;
	}//end recordRun()

	/**
	 * The log row of a detection run: a success, or a failure with the reason when the file was not detected.
	 *
	 * @param File           $file      The file that was detected.
	 * @param ImageDetection $detection The outcome.
	 *
	 * @return AnonymisationLog The row, without steps or creation time yet.
	 */
	private function detectionLog(File $file, ImageDetection $detection): AnonymisationLog {
		$run = new AnonymisationLog();
		$run->setFileId((int)$file->getId());
		$run->setMimeType((string)$file->getMimeType());
		$run->setEngine('ImageDetection');
		$run->setStatus(AnonymisationLog::STATUS_SUCCESS);
		$run->setReplacements(0);
		if ($detection->detected === false) {
			$run->setStatus(AnonymisationLog::STATUS_FAILURE);
			$run->setReason($detection->reason);
		}

		return $run;
	}//end detectionLog()

	/**
	 * The `image-detection` step of a detection run: `skipped` when the file was not detected.
	 *
	 * @param ImageDetection $detection The outcome.
	 *
	 * @return array<string, mixed> The step.
	 */
	private function detectionStep(ImageDetection $detection): array {
		$outcome = $detection->toArray();

		$step    = [
			'outcome' => 'ran',
			'objectDetection' => $outcome['objectDetection'],
			'objectDetectionReason' => $outcome['objectDetectionReason'],
			'detectors' => $outcome['detectors'],
			'checkedClasses' => $outcome['checkedClasses'],
			'regions' => count($outcome['regions']),
		];
		if ($detection->detected === false) {
			$step['outcome'] = 'skipped';
		}

		return $step;
	}//end detectionStep()
}//end class

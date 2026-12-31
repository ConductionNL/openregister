<?php

/**
 * Runs an app import under its own import job id, when there is a job recorder.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-an-app-configuration-import-must-run-under-its-own-import-job-id
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use Closure;
use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;

/**
 * Wraps an app import in an import job.
 *
 * Every audit row the import writes carries the job id; the job is ended in
 * `finally`, so a throwing import never leaks it. A job that created objects
 * is recorded per app id, and its id is returned as `importJobId`. Without a
 * recorder the import runs as it is and names no job.
 *
 * Moved out of ImportHandler unchanged; the import itself is passed in.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-an-app-configuration-import-must-run-under-its-own-import-job-id
 */
final class AppImportJobRun
{

	/**
	 * Constructor.
	 *
	 * @param AppImportJobRecorder|null $recorder The import job recorder, or null when jobs are not recorded.
	 */
	public function __construct(
		private readonly ?AppImportJobRecorder $recorder
	) {
	}//end __construct()

	/**
	 * Run an app import under its own import job id.
	 *
	 * Every audit row the import writes carries the id; the stamp is ended in
	 * `finally`, so a throwing import never leaks it. A job that created
	 * objects is recorded per app id, and its id is returned as
	 * `importJobId` (null when nothing traceable was created).
	 *
	 * @param AppImport     $import        The app import: its data, app id, version and force flag.
	 * @param Closure       $importJson    Runs the import and gives its result: `fn (): array`.
	 *
	 * @return array The import result plus `importJobId`.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-app-configuration-import-must-run-under-its-own-import-job-id
	 */
	public function run(AppImport $import, Closure $importJson): array {
		if ($this->recorder === null) {
			return $this->withoutJob(importJson: $importJson);
		}

		$result = $this->inJob(importJson: $importJson);
		$result['importJobId'] = $this->recordedJobId(
			job: new FinishedImportJob(
				appId: $import->appId,
				importJobId: $result['importJobId'],
				version: $import->version,
				objectsWritten: count((array)($result['objects'] ?? []))
			)
		);

		return $result;
	}//end run()

	/**
	 * Record a finished import job, and return its id only when the recorder kept it.
	 *
	 * @param FinishedImportJob $job The finished job.
	 *
	 * @return string|null The job id, or null when it was not recorded.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-app-configuration-import-must-run-under-its-own-import-job-id
	 */
	public function recordedJobId(FinishedImportJob $job): ?string {
		if ($this->recorder->recordFinished(job: $job) === true) {
			return $job->importJobId;
		}

		return null;
	}//end recordedJobId()

	/**
	 * Run the app JSON import without an import job recorder; the result names no job.
	 *
	 * @param Closure $importJson Runs the import.
	 *
	 * @return array The import result, with a null importJobId.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-app-configuration-import-must-run-under-its-own-import-job-id
	 */
	private function withoutJob(Closure $importJson): array {
		$result = $importJson();
		$result['importJobId'] = null;
		return $result;
	}//end withoutJob()

	/**
	 * Run the app JSON import inside a new import job, ending the job whatever happens.
	 *
	 * @param Closure $importJson Runs the import.
	 *
	 * @return array The import result, with the id of the job it ran in as importJobId.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-app-configuration-import-must-run-under-its-own-import-job-id
	 */
	private function inJob(Closure $importJson): array {
		$importJobId = $this->recorder->begin();
		try {
			$result = $importJson();
		} finally {
			$this->recorder->end();
		}

		$result['importJobId'] = $importJobId;
		return $result;
	}//end inJob()
}//end class

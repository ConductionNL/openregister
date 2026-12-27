<?php

/**
 * OpenRegister CheckSchemaSourcesJob.
 *
 * Once a day, marks schemas imported from a schema provider whose source changed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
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

namespace OCA\OpenRegister\BackgroundJob;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Service\SchemaImport\Check\SchemaSourceCheck;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Runs SchemaSourceCheck every 24 hours, time-insensitive, on by default; app config
 * `schema_import_nightly_check` = 'false' switches it off (no request, no write).
 * Stores the per-provider counts under `schema_import_nightly_summary` for the admin section.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
class CheckSchemaSourcesJob extends TimedJob {

	/**
	 * Constructor.
	 *
	 * @param ConfiguredJobRuntime $runtime The clock, app settings and log.
	 * @param SchemaSourceCheck    $check   The check.
	 */
	public function __construct(
		private readonly ConfiguredJobRuntime $runtime,
		private readonly SchemaSourceCheck $check,
	) {
		parent::__construct(time: $runtime->time);

		$this->setInterval(seconds: 86400);
		$this->setTimeSensitivity(sensitivity: IJob::TIME_INSENSITIVE);
		$this->setAllowParallelRuns(allow: false);
	}//end __construct()

	/**
	 * Run the check when it is switched on and keep its summary.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	#[\Override]
	protected function run($argument): void {
		$appConfig = $this->runtime->appConfig;
		if ($appConfig->getValueString('openregister', SchemaSourceCheck::SETTING, 'true') === 'false') {
			return;
		}

		$at = (new DateTimeImmutable('@'.$this->runtime->time->getTime()))->format(DateTimeInterface::ATOM);
		$providers = $this->check->run(at: $at);
		$appConfig->setValueString('openregister', SchemaSourceCheck::SUMMARY, (string) json_encode(['at' => $at, 'providers' => $providers]));
		$this->runtime->logger->info(message: '[CheckSchemaSourcesJob] Checked the imported schemas of '.count($providers).' schema provider(s).');
	}//end run()
}//end class

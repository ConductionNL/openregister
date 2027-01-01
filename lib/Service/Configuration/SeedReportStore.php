<?php

/**
 * SeedReportStore: the digest and the last report of the seed directory import.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @spec openspec/specs/data-import-export/spec.md#requirement-an-installation-is-seeded-from-an-operators-mounted-directory-without-the-admin-req-smd-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use DateTimeInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;

/**
 * Keeps what a seed run leaves behind in app config: the digest of the
 * directory it read and its report, and gives the moment a run is stamped with.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-an-installation-is-seeded-from-an-operators-mounted-directory-without-the-admin-req-smd-001
 */
class SeedReportStore {

	/**
	 * The app config key holding the digest of the last run.
	 */
	public const DIGEST_KEY = 'seed_directory_digest';

	/**
	 * The app config key holding the last report as JSON.
	 */
	public const REPORT_KEY = 'seed_directory_report';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig   $appConfig Keeps the digest and the last report.
	 * @param ITimeFactory $time      The moment of a run.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * The last stored report, or null when there is none or it does not decode.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-installation-is-seeded-from-an-operators-mounted-directory-without-the-admin-req-smd-001
	 */
	public function lastReport(): ?array {
		$stored = $this->appConfig->getValueString('openregister', self::REPORT_KEY, '', lazy: true);
		if ($stored === '') {
			return null;
		}

		$report = json_decode($stored, true);
		if (is_array($report) === false) {
			return null;
		}

		return $report;
	}//end lastReport()

	/**
	 * Whether this digest is the one the last run remembered, and that run left a
	 * report; without one the directory is imported again so the console has one.
	 *
	 * @param string $digest The directory's digest now.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-installation-is-seeded-from-an-operators-mounted-directory-without-the-admin-req-smd-001
	 */
	public function isLastDigest(string $digest): bool {
		if ($this->lastReport() === null) {
			return false;
		}

		return $digest === $this->appConfig->getValueString('openregister', self::DIGEST_KEY, '');
	}//end isLastDigest()

	/**
	 * Store the report, and the digest when the directory was read.
	 *
	 * The report is stored first and encoded so that a file name or message that
	 * is not valid UTF-8 cannot blank it: a blank report with a remembered digest
	 * made the console say no seed had run while the job ran every five minutes.
	 *
	 * @param SeedReport  $report The report.
	 * @param string|null $digest The digest to remember; null when the directory was not read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-installation-is-seeded-from-an-operators-mounted-directory-without-the-admin-req-smd-001
	 */
	public function remember(SeedReport $report, ?string $digest): void {
		$encoded = json_encode($report->toArray(), (JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR));
		if ($encoded === false) {
			return;
		}

		$this->appConfig->setValueString('openregister', self::REPORT_KEY, $encoded, lazy: true);

		if ($digest !== null) {
			$this->appConfig->setValueString('openregister', self::DIGEST_KEY, $digest);
		}
	}//end remember()

	/**
	 * Now, ISO 8601.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-installation-is-seeded-from-an-operators-mounted-directory-without-the-admin-req-smd-001
	 */
	public function moment(): string {
		return $this->time->getDateTime()->format(DateTimeInterface::ATOM);
	}//end moment()
}//end class

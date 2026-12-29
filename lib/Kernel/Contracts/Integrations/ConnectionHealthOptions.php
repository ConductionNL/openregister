<?php

/**
 * ConnectionHealthOptions: the options of the connection-health report kind.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ScheduledReportInterface;

/**
 * The kinds a scheduled report may have, and the options of the connection-health kind.
 *
 * Plain values without dependencies: the scheduled reports (Configuration) validate
 * them before a report is stored, and the report itself (Integrations) reads them on a run.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
 */
final class ConnectionHealthOptions {

	/**
	 * The kinds a scheduled report may have.
	 *
	 * @var array<int, string>
	 */
	public const KINDS = [
		ScheduledReportInterface::KIND_EXPORT,
		ScheduledReportInterface::KIND_CONNECTION_HEALTH,
		ScheduledReportInterface::KIND_REPORT_TEMPLATE,
	];

	/**
	 * The lookback when none is given, in hours.
	 */
	public const DEFAULT_LOOKBACK_HOURS = 24;

	/**
	 * The run record of a quiet day under onlyWhenAttention.
	 */
	public const QUIET_DAY = 'Nothing needed attention; no mail sent';

	/**
	 * Validate and normalise the options of a connection-health report.
	 *
	 * @param mixed $options The submitted options.
	 *
	 * @return array{onlyWhenAttention: bool, lookbackHours: int} The options.
	 *
	 * @throws InvalidArgumentException When they are not valid.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
	 */
	public static function normalise(mixed $options): array {
		if ($options === null) {
			$options = [];
		}

		if (is_array($options) === false) {
			throw new InvalidArgumentException('options must be an object.');
		}

		$quietDays = ($options['onlyWhenAttention'] ?? false);
		if (is_bool($quietDays) === false) {
			throw new InvalidArgumentException('options.onlyWhenAttention must be true or false.');
		}

		return ['onlyWhenAttention' => $quietDays, 'lookbackHours' => self::lookbackHours(options: $options)];
	}//end normalise()

	/**
	 * The look-back window in hours: the default when absent, else a whole number from 1 to 168.
	 *
	 * @param array<mixed> $options The submitted options.
	 *
	 * @return int The hours.
	 *
	 * @throws InvalidArgumentException When the value is not a whole number from 1 to 168.
	 */
	private static function lookbackHours(array $options): int {
		$lookback = ($options['lookbackHours'] ?? self::DEFAULT_LOOKBACK_HOURS);
		if (is_int($lookback) === false || $lookback < 1 || $lookback > 168) {
			throw new InvalidArgumentException('options.lookbackHours must be a whole number from 1 to 168.');
		}

		return $lookback;
	}//end lookbackHours()
}//end class

<?php

/**
 * OpenRegister connection report kind.
 *
 * The `connection-health` kind of a scheduled report: its options, and its run.
 * A run builds the report as whoever is in the session, which during a
 * scheduled run is the report's owner.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Connection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Connection;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ConnectionHealthOptions;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ConnectionHealthReportInterface;
use OCA\OpenRegister\Kernel\Contracts\ScheduledReportInterface;
use OCA\OpenRegister\Kernel\Contracts\ScheduledTemplateReportInterface;

/**
 * Options and run of the connection-health report kind.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
 */
class ConnectionReportKind implements ConnectionHealthReportInterface {

	/**
	 * The kind of an object export, the default.
	 */
	public const EXPORT = ScheduledReportInterface::KIND_EXPORT;

	/**
	 * The kind of the daily connection report.
	 */
	public const CONNECTION_HEALTH = ScheduledReportInterface::KIND_CONNECTION_HEALTH;

	/**
	 * The kinds a scheduled report may have.
	 *
	 * @var array<int, string>
	 */
	public const KINDS = ConnectionHealthOptions::KINDS;

	/**
	 * The lookback when none is given, in hours.
	 */
	public const DEFAULT_LOOKBACK_HOURS = ConnectionHealthOptions::DEFAULT_LOOKBACK_HOURS;

	/**
	 * The run record of a quiet day under onlyWhenAttention.
	 */
	public const QUIET_DAY = ConnectionHealthOptions::QUIET_DAY;

	/**
	 * The report template this kind renders.
	 */
	public const TEMPLATE = 'connection-health-report';

	/**
	 * Constructor.
	 *
	 * @param ScheduledTemplateReportInterface $templates Renders the template on the report engine.
	 * @param ConnectionHealthTemplateMail     $mail      Reads the mail out of the json render.
	 *
	 * @spec openspec/changes/connection-health-report-engine-template/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
	 */
	public function __construct(
		private readonly ScheduledTemplateReportInterface $templates,
		private readonly ConnectionHealthTemplateMail $mail,
	) {
	}//end __construct()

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
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ConnectionHealthOptions::normalise() is that kind's pure option validator.
	 */
	public static function options(mixed $options): array {
		return ConnectionHealthOptions::normalise(options: $options);
	}//end options()

	/**
	 * Run the report: the CSV with its row count, and what the mail says.
	 *
	 * @param array<string, mixed> $options The stored options.
	 * @param DateTimeImmutable    $now     The end of the lookback.
	 *
	 * @return array{bytes: string, rowCount: int, attention: int, subject: string, lines: array<int, string>, quiet: bool} The run.
	 *
	 * @throws \RuntimeException When register `integriq` or the template does not exist.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
	 */
	#[\Override]
	public function run(array $options, DateTimeImmutable $now): array {
		$options = self::options(options: $options);
		$window = ['hours' => $options['lookbackHours'], 'now' => $now];
		$mail = $this->mail->mail(json: $this->render(window: $window, format: 'json'), now: $now);
		$csv = $this->render(window: $window, format: 'csv');

		return [
			'bytes' => $csv,
			'rowCount' => self::csvRows(csv: $csv),
			'attention' => $mail['attention'],
			'subject' => $mail['subject'],
			'lines' => $mail['lines'],
			'quiet' => ($options['onlyWhenAttention'] === true && $mail['attention'] === 0),
		];
	}//end run()

	/**
	 * The template rendered on the engine over the lookback window, in one format.
	 *
	 * @param array{hours: int, now: DateTimeImmutable} $window The lookback in hours and its end.
	 * @param string                                    $format json or csv.
	 *
	 * @return string The rendered bytes.
	 */
	private function render(array $window, string $format): string {
		$options = ['templateId' => self::TEMPLATE, 'period' => 'last-hours', 'hours' => $window['hours'], 'format' => $format];

		return $this->templates->run(options: $options, now: $window['now'])['bytes'];
	}//end render()

	/**
	 * The non-empty lines of the engine's csv.
	 *
	 * @param string $csv The csv.
	 *
	 * @return int The line count.
	 */
	private static function csvRows(string $csv): int {
		$lines = preg_split('/\r\n|\n/', $csv);
		if ($lines === false) {
			return 0;
		}

		return count(array_filter($lines, static fn (string $line): bool => trim($line, " ,\u{FEFF}") !== ''));
	}//end csvRows()
}//end class

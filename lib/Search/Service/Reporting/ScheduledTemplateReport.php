<?php

/**
 * The `report-template` kind of a scheduled report.
 *
 * A scheduled report of this kind runs a report template (an object of the
 * `report-templates` schema) over the period that just ended, as the report's
 * owner, and hands the rendered file to the scheduled report's Files and
 * e-mail delivery. The period is named relative to the run: the previous day,
 * week (Monday to Sunday), month, quarter or year, so a report scheduled for
 * Monday 08:00 with `previous-week` always covers last week.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Kernel\Contracts\ScheduledReportInterface;
use OCA\OpenRegister\Kernel\Contracts\ScheduledTemplateReportInterface;

/**
 * Options and run of the report-template kind.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
 */
class ScheduledTemplateReport implements ScheduledTemplateReportInterface {

	/**
	 * The kind this class runs.
	 */
	public const KIND = ScheduledReportInterface::KIND_REPORT_TEMPLATE;

	/**
	 * The periods a run may cover, each ending the day before the run.
	 *
	 * @var array<int, string>
	 */
	public const PERIODS = ['previous-day', 'previous-week', 'previous-month', 'previous-quarter', 'previous-year', 'last-hours'];

	/**
	 * The period when none is given.
	 */
	public const DEFAULT_PERIOD = 'previous-month';

	/**
	 * The format when none is given.
	 */
	public const DEFAULT_FORMAT = 'pdf';

	/**
	 * Constructor.
	 *
	 * @param ReportTemplateGenerator    $generator    Renders a template over a period.
	 * @param MagicObjectFinderInterface $objectMapper Loads the template with the caller's rights.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
	 */
	public function __construct(
		private readonly ReportTemplateGenerator $generator,
		private readonly MagicObjectFinderInterface $objectMapper,
	) {
	}//end __construct()

	/**
	 * Validate and normalise the options of a report-template report.
	 *
	 * @param mixed $options The submitted options.
	 *
	 * @return array{templateId: string, period: string, format: string, parameters?: array<string, mixed>} The options.
	 *
	 * @throws InvalidArgumentException When they are not valid.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
	 */
	public static function options(mixed $options): array {
		if (is_array($options) === false) {
			throw new InvalidArgumentException('A report-template report needs options with a templateId.');
		}

		return [
			'templateId' => self::templateIdOf(options: $options),
			'period'     => self::periodOf(options: $options),
			'format'     => self::formatOf(options: $options),
		] + self::hoursOf(options: $options) + self::parametersOf(options: $options);
	}//end options()

	/**
	 * The hours of a `last-hours` period as `['hours' => n]`, nothing for the other periods.
	 *
	 * @param array<string, mixed> $options The report's options.
	 *
	 * @return array<string, int>
	 *
	 * @throws InvalidArgumentException When a `last-hours` period has no whole number of hours from 1 to 168.
	 *
	 * @spec openspec/changes/report-period-last-hours/specs/rapportage-bi-export/spec.md#requirement-a-scheduled-template-can-run-over-the-last-hours
	 */
	private static function hoursOf(array $options): array {
		if (($options['period'] ?? null) !== 'last-hours') {
			return [];
		}

		$hours = ($options['hours'] ?? null);
		if (is_int($hours) === false || $hours < 1 || $hours > 168) {
			throw new InvalidArgumentException('options.hours must be a whole number from 1 to 168 for the last-hours period.');
		}

		return ['hours' => $hours];
	}//end hoursOf()

	/**
	 * The template id of the options, trimmed.
	 *
	 * @param array<string, mixed> $options The report's options.
	 *
	 * @return string The template id.
	 *
	 * @throws InvalidArgumentException When it is missing or not a non-empty string or integer.
	 */
	private static function templateIdOf(array $options): string {
		$templateId = $options['templateId'] ?? null;
		if ((is_string($templateId) === false && is_int($templateId) === false) || trim((string)$templateId) === '') {
			throw new InvalidArgumentException('options.templateId is required for a report-template report.');
		}

		return trim((string)$templateId);
	}//end templateIdOf()

	/**
	 * The period of the options, the default when none is given.
	 *
	 * @param array<string, mixed> $options The report's options.
	 *
	 * @return string The period.
	 *
	 * @throws InvalidArgumentException When the period is not one of PERIODS.
	 */
	private static function periodOf(array $options): string {
		$period = (string)($options['period'] ?? self::DEFAULT_PERIOD);
		if (in_array($period, self::PERIODS, true) === false) {
			throw new InvalidArgumentException(sprintf('options.period must be one of: %s', implode(', ', self::PERIODS)));
		}

		return $period;
	}//end periodOf()

	/**
	 * The stored parameter values of the options as `['parameters' => map]`, nothing when none are given.
	 *
	 * Left out when empty, so existing schedules keep their shape.
	 *
	 * @param array<string, mixed> $options The report's options.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When they are not a map.
	 */
	private static function parametersOf(array $options): array {
		$parameters = ($options['parameters'] ?? []);
		if (is_array($parameters) === false) {
			throw new InvalidArgumentException('options.parameters must be a map of parameter name to value.');
		}

		if ($parameters === []) {
			return [];
		}

		return ['parameters' => $parameters];
	}//end parametersOf()

	/**
	 * The format of the options, lower-cased, the default when none is given.
	 *
	 * @param array<string, mixed> $options The report's options.
	 *
	 * @return string The format.
	 *
	 * @throws InvalidArgumentException When the format is not one the renderer writes.
	 */
	private static function formatOf(array $options): string {
		$format = strtolower((string)($options['format'] ?? self::DEFAULT_FORMAT));
		if (in_array($format, ReportRenderService::FORMATS, true) === false) {
			throw new InvalidArgumentException(sprintf('options.format must be one of: %s', implode(', ', ReportRenderService::FORMATS)));
		}

		return $format;
	}//end formatOf()

	/**
	 * Validate and normalise the options of a report-template report.
	 *
	 * @param mixed $options The submitted options.
	 *
	 * @return array{templateId: string, period: string, format: string, parameters?: array<string, mixed>} The options.
	 *
	 * @throws InvalidArgumentException When they are not valid.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
	 */
	#[\Override]
	public function validOptions(mixed $options): array {
		return self::options(options: $options);
	}//end validOptions()

	/**
	 * The period that ended the day before `$now`.
	 *
	 * @param string            $period One of `PERIODS`.
	 * @param DateTimeImmutable $now    The run's moment.
	 * @param int               $hours  The hours of a `last-hours` period.
	 *
	 * @return ReportPeriod Both bounds inclusive.
	 *
	 * @throws InvalidArgumentException When the period is unknown.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportPeriod::lastHours() is the period's named constructor for a window of hours.
	 */
	public static function periodFor(string $period, DateTimeImmutable $now, int $hours = 0): ReportPeriod {
		$today = $now->setTime(0, 0);

		return match ($period) {
			'previous-day'     => self::previousDay(today: $today),
			'previous-week'    => self::previousWeek(today: $today),
			'previous-month'   => self::previousMonth(today: $today),
			'previous-quarter' => self::previousQuarter(today: $today),
			'previous-year'    => self::previousYear(today: $today),
			'last-hours'       => ReportPeriod::lastHours(end: $now, hours: $hours),
			default            => throw new InvalidArgumentException(sprintf('options.period must be one of: %s', implode(', ', self::PERIODS))),
		};
	}//end periodFor()

	/**
	 * The day before today.
	 *
	 * @param DateTimeImmutable $today Today, at midnight.
	 *
	 * @return ReportPeriod The period.
	 */
	private static function previousDay(DateTimeImmutable $today): ReportPeriod {
		$day = $today->modify('-1 day')->format('Y-m-d');

		return new ReportPeriod(from: $day, to: $day);
	}//end previousDay()

	/**
	 * Monday to Sunday of the week before this one.
	 *
	 * @param DateTimeImmutable $today Today, at midnight.
	 *
	 * @return ReportPeriod The period.
	 */
	private static function previousWeek(DateTimeImmutable $today): ReportPeriod {
		$monday = $today->modify('monday this week')->modify('-7 days');

		return new ReportPeriod(from: $monday->format('Y-m-d'), to: $monday->modify('+6 days')->format('Y-m-d'));
	}//end previousWeek()

	/**
	 * The first to the last day of the month before this one.
	 *
	 * @param DateTimeImmutable $today Today, at midnight.
	 *
	 * @return ReportPeriod The period.
	 */
	private static function previousMonth(DateTimeImmutable $today): ReportPeriod {
		$first = $today->modify('first day of previous month');

		return new ReportPeriod(from: $first->format('Y-m-d'), to: $first->format('Y-m-t'));
	}//end previousMonth()

	/**
	 * The calendar quarter before this one.
	 *
	 * @param DateTimeImmutable $today Today, at midnight.
	 *
	 * @return ReportPeriod The period.
	 */
	private static function previousQuarter(DateTimeImmutable $today): ReportPeriod {
		$startMonth   = ((intdiv(((int)$today->format('n') - 1), 3) * 3) + 1);
		$quarterStart = $today->setDate((int)$today->format('Y'), $startMonth, 1)->modify('-3 months');
		$quarterEnd   = $quarterStart->modify('+2 months');

		return new ReportPeriod(from: $quarterStart->format('Y-m-d'), to: $quarterEnd->format('Y-m-t'));
	}//end previousQuarter()

	/**
	 * The calendar year before this one.
	 *
	 * @param DateTimeImmutable $today Today, at midnight.
	 *
	 * @return ReportPeriod The period.
	 */
	private static function previousYear(DateTimeImmutable $today): ReportPeriod {
		$year = ((int)$today->format('Y') - 1);

		return new ReportPeriod(from: $year . '-01-01', to: $year . '-12-31');
	}//end previousYear()

	/**
	 * Render the template over the period, as whoever is in the session.
	 *
	 * During a scheduled run that is the report's owner, so the template and
	 * every section are read with the owner's rights; a section the owner may
	 * not read fails the run rather than leaving the section out.
	 *
	 * @param array<string, mixed> $options The stored options.
	 * @param DateTimeImmutable    $now     The run's moment.
	 *
	 * @return array{bytes: string, rowCount: int, extension: string} The file and its extension.
	 *
	 * @throws InvalidArgumentException When the options or the template are not valid.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the owner may not read a section.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
	 */
	#[\Override]
	public function run(array $options, DateTimeImmutable $now): array {
		$options = self::options(options: $options);
		$identifier = $options['templateId'];
		$arg = $identifier;
		if (ctype_digit($identifier) === true) {
			$arg = (int)$identifier;
		}

		$template = $this->objectMapper->find($arg)->getObject();

		$rendered = $this->generator->generate(
			template: (new ReportParameters())->bind(template: $template, values: ($options['parameters'] ?? [])),
			period: self::periodFor(period: $options['period'], now: $now, hours: ($options['hours'] ?? 0)),
			format: $options['format']
		);

		return ['bytes' => $rendered['bytes'], 'rowCount' => 0, 'extension' => $options['format']];
	}//end run()
}//end class

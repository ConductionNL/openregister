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
	public const PERIODS = ['previous-day', 'previous-week', 'previous-month', 'previous-quarter', 'previous-year'];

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
	 * Validate and normalise the options of a report-template report (the contract's instance form of options()).
	 *
	 * @param mixed $options The submitted options.
	 *
	 * @return array{templateId: string, period: string, format: string} The options.
	 *
	 * @throws InvalidArgumentException When they are not valid.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
	 */
	public function normaliseOptions(mixed $options): array {
		return self::options(options: $options);
	}//end normaliseOptions()

	/**
	 * Validate and normalise the options of a report-template report.
	 *
	 * @param mixed $options The submitted options.
	 *
	 * @return array{templateId: string, period: string, format: string} The options.
	 *
	 * @throws InvalidArgumentException When they are not valid.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
	 */
	public static function options(mixed $options): array {
		if (is_array($options) === false) {
			throw new InvalidArgumentException('A report-template report needs options with a templateId.');
		}

		$templateId = $options['templateId'] ?? null;
		if ((is_string($templateId) === false && is_int($templateId) === false) || trim((string)$templateId) === '') {
			throw new InvalidArgumentException('options.templateId is required for a report-template report.');
		}

		$period = (string)($options['period'] ?? self::DEFAULT_PERIOD);
		if (in_array($period, self::PERIODS, true) === false) {
			throw new InvalidArgumentException(sprintf('options.period must be one of: %s', implode(', ', self::PERIODS)));
		}

		$format = strtolower((string)($options['format'] ?? self::DEFAULT_FORMAT));
		if (in_array($format, ReportRenderService::FORMATS, true) === false) {
			throw new InvalidArgumentException(sprintf('options.format must be one of: %s', implode(', ', ReportRenderService::FORMATS)));
		}

		return ['templateId' => trim((string)$templateId), 'period' => $period, 'format' => $format];
	}//end options()

	/**
	 * The period that ended the day before `$now`.
	 *
	 * @param string            $period One of `PERIODS`.
	 * @param DateTimeImmutable $now    The run's moment.
	 *
	 * @return ReportPeriod Both bounds inclusive.
	 *
	 * @throws InvalidArgumentException When the period is unknown.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
	 */
	public static function periodFor(string $period, DateTimeImmutable $now): ReportPeriod {
		$today = $now->setTime(0, 0);
		switch ($period) {
			case 'previous-day':
				$day = $today->modify('-1 day')->format('Y-m-d');
				return new ReportPeriod(from: $day, to: $day);
			case 'previous-week':
				$monday = $today->modify('monday this week')->modify('-7 days');
				return new ReportPeriod(from: $monday->format('Y-m-d'), to: $monday->modify('+6 days')->format('Y-m-d'));
			case 'previous-month':
				$first = $today->modify('first day of previous month');
				return new ReportPeriod(from: $first->format('Y-m-d'), to: $first->format('Y-m-t'));
			case 'previous-quarter':
				$startMonth = ((intdiv(((int)$today->format('n') - 1), 3) * 3) + 1);
				$quarterStart = $today->setDate((int)$today->format('Y'), $startMonth, 1)->modify('-3 months');
				$quarterEnd = $quarterStart->modify('+2 months');
				return new ReportPeriod(from: $quarterStart->format('Y-m-d'), to: $quarterEnd->format('Y-m-t'));
			case 'previous-year':
				$year = ((int)$today->format('Y') - 1);
				return new ReportPeriod(from: $year . '-01-01', to: $year . '-12-31');
			default:
				throw new InvalidArgumentException(sprintf('options.period must be one of: %s', implode(', ', self::PERIODS)));
		}//end switch
	}//end periodFor()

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
	public function run(array $options, DateTimeImmutable $now): array {
		$options = self::options(options: $options);
		$identifier = $options['templateId'];
		$arg = $identifier;
		if (ctype_digit($identifier) === true) {
			$arg = (int)$identifier;
		}

		$template = $this->objectMapper->find($arg)->getObject();
		if (is_array($template) === false) {
			$template = [];
		}

		$rendered = $this->generator->generate(
			template: $template,
			period: self::periodFor(period: $options['period'], now: $now),
			format: $options['format']
		);

		return ['bytes' => $rendered['bytes'], 'rowCount' => 0, 'extension' => $options['format']];
	}//end run()
}//end class

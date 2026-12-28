<?php

/**
 * Report template generator.
 *
 * Generates a report from a report template: an object of the
 * `report-templates` schema that declares its data source (register, schema,
 * filters), the date property a period narrows, and its sections. Each
 * section is one aggregation over that source in the requested period:
 *
 *   - `total`   one number;
 *   - `grouped` a count (or sum, avg, min, max) per value of `groupBy`, with
 *               every key the section lists in `rows` present, 0 included;
 *   - `series`  a count per `interval` bucket (day, week, month, quarter,
 *               year) of the date property, every bucket present;
 *   - `metric`  a calculated metric: an `expression` over aggregations
 *               (`COUNT(status='afgehandeld') / COUNT(*) * 100`), rounded
 *               to `decimals`, with an optional threshold `level`.
 *
 * A template with `"logReads": true` writes one `read` audit entry per
 * object a render counted, once per object, attributed to the user who
 * rendered it and naming the template; entries are written in bulk when
 * the request ends. Without the option nothing is logged.
 *
 * A section with `compareWithPreviousYear` is followed by the same section
 * over the period one year earlier, one with `compareWithPreviousPeriod` by
 * the period of the same length just before it, and one with `years: N` is
 * preceded by the same days in the N - 1 years before, oldest first. Sections run with the caller's rights:
 * a section the caller may not read refuses the whole report, so a report
 * is never handed out with a section silently missing.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Exception\NotAuthorizedException;

/**
 * Turns a report template and a period into a rendered report.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) It joins the section query, the writers and the audience.
 */
class ReportTemplateGenerator {
	/**
	 * The section types a template may declare.
	 *
	 * @var array<int, string>
	 */
	public const SECTION_TYPES = ['total', 'grouped', 'series', 'metric', ReportAuditChainSection::TYPE];

	/**
	 * The most years one section may show side by side.
	 *
	 * @var int
	 */
	public const MAX_YEARS = 20;

	/**
	 * The date property a period narrows when the template names none.
	 *
	 * @var string
	 */
	public const DEFAULT_DATE_FIELD = '_created';

	/**
	 * Constructor.
	 *
	 * @param ReportSectionQuery $sectionQuery Counts each section with the caller's rights.
	 * @param ReportRenderService $renderService Writes the report in the chosen format.
	 * @param ReportTemplateAudience|null $audience Decides who may render a template that names an audience; without it such a template is refused.
	 * @param ReportGroupedExtras $grouped Lists a grouped section's whole vocabulary and notes values counted twice; each is optional.
	 * @param ReportAuditChainSection|null $auditChain Verifies the audit-trail chain of an `audit-chain` section's objects;
	 *                                                 without it such a section is refused.
	 * @param ReportAuditTrailCounts|null $auditTrail Counts a template whose data source is the audit trail; without it such a template is refused.
	 * @param ReportReadLog|null $readLog Logs the counted objects of a template with `logReads: true`.
	 */
	public function __construct(
		private readonly ReportSectionQuery $sectionQuery,
		private readonly ReportRenderService $renderService,
		private readonly ?ReportTemplateAudience $audience = null,
		private readonly ReportGroupedExtras $grouped = new ReportGroupedExtras(),
		private readonly ?ReportAuditChainSection $auditChain = null,
		private readonly ?ReportAuditTrailCounts $auditTrail = null,
		private readonly ?ReportReadLog $readLog = null,
	) {
	}//end __construct()

	/**
	 * Generate a report from a template over a period.
	 *
	 * @param array<string, mixed> $template The template object's data.
	 * @param ReportPeriod $period The period, both bounds inclusive dates.
	 * @param string $format One of `ReportRenderService::FORMATS`.
	 *
	 * @return array{mime: string, filename: string, bytes: string}
	 *
	 * @throws InvalidArgumentException When the template, a section or the format is invalid.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read a section's schema.
	 * @throws \RuntimeException When a section's register or schema does not exist.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportSectionWithin is a stateless helper over the template's sections; there is nothing to inject.
	 */
	public function generate(array $template, ReportPeriod $period, string $format): array {
		$this->assertAudience(template: $template);
		if (array_key_exists('fiscalYearStart', $template) === true) {
			new ReportFiscalYear(startMonth: (int)$template['fiscalYearStart']);
		}

		// Checked before anything is read, like the sections.
		$this->readLog?->wanted(template: $template);
		$resolved = $this->resolvedSections(template: $template, period: $period);
		$this->readLog?->record(template: $template, counted: $this->countedSources(template: $template, period: $period));

		$content = new ReportContent(
			dashboard: $this->reportPayload(template: $template, period: $period, widgets: array_column($resolved, 'widget')),
			resolvedWidgets: $resolved
		);

		return $this->renderService->renderContent(content: $content, format: $format);
	}//end generate()

	/**
	 * Every section resolved over the period in template order, each with its earlier years and
	 * compared periods (see periodBlocks()). Sections are computed in dependency order, so a `within` section sees the keys of
	 * the section it names.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param ReportPeriod         $period   The period.
	 *
	 * @return list<array{widget: array<string, mixed>, data: array<string, mixed>}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function resolvedSections(array $template, ReportPeriod $period): array {
		$sections   = $this->sections(template: $template);
		$run        = ['template' => $template, 'period' => $period, 'state' => new ReportRenderState()];
		$byPosition = [];
		foreach ($run['state']->order(sections: $sections) as $position) {
			$byPosition[$position] = $this->renderedSection(section: $sections[$position], run: $run);
		}

		ksort($byPosition);
		return array_merge(...array_values($byPosition));
	}//end resolvedSections()

	/**
	 * The source and period of every count a render makes, a section's earlier years and compared
	 * periods included, for the read log.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param ReportPeriod         $period   The period.
	 *
	 * @return list<array{0: ReportSectionSource, 1: ReportPeriod}>
	 *
	 * @spec openspec/changes/report-read-logging/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function countedSources(array $template, ReportPeriod $period): array {
		$counted = [];
		foreach ($this->sections(template: $template) as $section) {
			$source = new ReportSectionSource(template: $template, section: $section);
			if ($source->type !== 'objects') {
				// An audit-trail section counts trail entries, not objects: there is no object read to log.
				continue;
			}

			foreach ($this->sectionPeriods(section: $section, period: $period) as $counts) {
				$counted[] = [$source, $counts];
			}
		}

		return $counted;
	}//end countedSources()

	/**
	 * Refuse a template whose audience the signed-in user is outside of; one that names an audience is refused when nobody can decide.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the user may not render the template.
	 */
	private function assertAudience(array $template): void {
		// The same absent values ReportTemplateAudience::allows() treats as no audience; a false, 0 or "0" is malformed and refused.
		if (in_array(needle: ($template['audience'] ?? null), haystack: [null, [], ''], strict: true) === true) {
			return;
		}

		if ($this->audience === null) {
			throw new NotAuthorizedException(message: 'You may not render this report template.');
		}

		$this->audience->assertAllowed(template: $template);
	}//end assertAudience()

	/**
	 * One section as its resolved widgets: its period blocks around the requested period.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param array{template: array<string, mixed>, period: ReportPeriod, state: ReportRenderState} $run The render's template, period and state.
	 *
	 * @return array<int, array{widget: array<string, mixed>, data: array<string, mixed>}>
	 *
	 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
	 */
	private function renderedSection(array $section, array $run): array {
		if ((string)($section['type'] ?? 'grouped') === ReportAuditChainSection::TYPE) {
			return [$this->auditChainSection(section: $section, run: $run)];
		}

		$current = $this->resolvedSection(template: $run['template'], section: $section, period: $run['period'], sets: $run['state']->sets());
		$current['data'] = $run['state']->settle(section: $section, data: $current['data']);
		return $this->periodBlocks(template: $run['template'], section: $section, period: $run['period'], current: $current);
	}//end renderedSection()

	/**
	 * An `audit-chain` section: the chain check over the audit-trail rows of its objects in the requested period.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param array{template: array<string, mixed>, period: ReportPeriod, state: ReportRenderState} $run The render's template, period and state.
	 *
	 * @return array{widget: array<string, mixed>, data: array<string, mixed>}
	 *
	 * @throws InvalidArgumentException When this instance cannot verify the chain.
	 * @throws NotAuthorizedException When the caller may not read the audit trail or the schema.
	 *
	 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
	 */
	private function auditChainSection(array $section, array $run): array {
		if ($this->auditChain === null) {
			throw new InvalidArgumentException('This instance cannot verify the audit-trail chain of a report section.');
		}

		$source = new ReportSectionSource(template: $run['template'], section: $section);
		return [
			'widget' => [
				'title' => (string)($section['title'] ?? $section['key'] ?? ''),
				'subtitle' => $run['period']->label(),
				'type' => ReportAuditChainSection::TYPE,
				'dataSource' => ['mode' => 'aggregation', 'register' => $source->register, 'schema' => $source->schema],
			],
			'data' => $this->auditChain->data(source: $source, period: $run['period']),
		];
	}//end auditChainSection()

	/**
	 * The template's sections, each checked before anything is read.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When the template has no sections or one is malformed.
	 */
	private function sections(array $template): array {
		$sections = ($template['sections'] ?? null);
		if (is_array($sections) === false || $sections === []) {
			throw new InvalidArgumentException('A report template MUST carry a non-empty `sections` array.');
		}

		foreach ($sections as $index => $section) {
			$this->assertSection(section: $section, index: $index);
			$this->assertColumnBy(section: $section, index: $index);
			$this->assertYears(section: $section, index: $index);
			// A malformed forecast is refused before anything is read.
			new ReportSeriesForecast(section: $section);
		}

		return array_values($sections);
	}//end sections()

	/**
	 * Refuse a section without a known type or the field its type needs.
	 *
	 * @param mixed $section The section.
	 * @param int|string $index Its position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section is malformed.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportMetricLevel::thresholds() is a stateless validator over its argument; there is nothing to inject.
	 */
	private function assertSection(mixed $section, int|string $index): void {
		$type = '';
		if (is_array($section) === true) {
			$type = (string)($section['type'] ?? 'grouped');
		}

		if (in_array(needle: $type, haystack: self::SECTION_TYPES, strict: true) === false) {
			throw new InvalidArgumentException(
				sprintf('Section %s MUST have a type of: %s', (string)$index, implode(', ', self::SECTION_TYPES))
			);
		}

		if ($type === 'grouped') {
			$this->assertGroupedSection(section: (array) $section, index: $index);
		}

		if ($type === 'metric') {
			// Parsed before anything is read, so a typo is a 400 rather than half a report.
			new ReportMetricExpression(expression: (string)($section['expression'] ?? ''));
			ReportMetricLevel::thresholds(thresholds: ($section['thresholds'] ?? []));
		}
	}//end assertSection()

	/**
	 * Refuse a grouped section without `groupBy` or with a malformed metric list.
	 *
	 * Checked before anything is read, so a malformed metric list is a 400 rather than half a report.
	 *
	 * @param array<string, mixed> $section The grouped section.
	 * @param int|string           $index   Its position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section is malformed.
	 *
	 * @spec openspec/changes/report-pivot-sections/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-must-support-several-metrics
	 */
	private function assertGroupedSection(array $section, int|string $index): void {
		if (is_string($section['groupBy'] ?? null) === false) {
			throw new InvalidArgumentException(sprintf('Grouped section %s MUST name `groupBy`', (string)$index));
		}

		$this->sectionQuery->assertGrouped(section: $section);
	}//end assertGroupedSection()

	/**
	 * Refuse a `years` that is not a whole number from 1 to `MAX_YEARS`.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param int|string $index Its position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When `years` is out of range or not a whole number.
	 */
	private function assertYears(array $section, int|string $index): void {
		if (array_key_exists('years', $section) === false) {
			return;
		}

		$years = $section['years'];
		if (is_int($years) === false || $years < 1 || $years > self::MAX_YEARS) {
			throw new InvalidArgumentException(sprintf('Section %s: `years` MUST be a whole number from 1 to %d', (string)$index, self::MAX_YEARS));
		}
	}//end assertYears()

	/**
	 * Refuse a `columnBy` that is not a second field on a grouped section.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param int|string $index Its position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When `columnBy` is misplaced, empty or equal to `groupBy`.
	 */
	private function assertColumnBy(array $section, int|string $index): void {
		if (($section['columnBy'] ?? null) === null || $this->isSecondField(section: $section) === true) {
			return;
		}

		throw new InvalidArgumentException(
			sprintf('Section %s: `columnBy` MUST name a second field, other than `groupBy`, on a grouped section', (string)$index)
		);
	}//end assertColumnBy()

	/**
	 * Whether the section's `columnBy` is a field other than its `groupBy`, on a grouped section.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 */
	private function isSecondField(array $section): bool {
		$columnBy = $section['columnBy'];
		$grouped = ((string)($section['type'] ?? 'grouped') === 'grouped');

		return ($grouped === true && is_string($columnBy) === true && $columnBy !== '' && $columnBy !== ($section['groupBy'] ?? null));
	}//end isSecondField()

	/**
	 * One section as a widget and its data over a period.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod $period The period.
	 * @param array<string, array{within: int, groups: int}> $sets The sections rendered so far, by key.
	 *
	 * @return array{widget: array<string, mixed>, data: array<string, mixed>}
	 */
	private function resolvedSection(array $template, array $section, ReportPeriod $period, array $sets = []): array {
		$source = new ReportSectionSource(template: $template, section: $section);
		$data = $this->sectionData(run: new ReportSectionRun(source: $source, section: $section, period: $period), sets: $sets);
		$subtitle = $period->label();
		if (($data['note'] ?? null) === ReportMultiValueGroups::NOTE) {
			$subtitle .= ' · ' . ReportMultiValueGroups::NOTE;
		}

		return [
			'widget' => [
				'title' => (string)($section['title'] ?? $section['key'] ?? ''),
				'subtitle' => $subtitle,
				'type' => (string)($section['type'] ?? 'grouped'),
				'dataSource' => ['mode' => 'aggregation', 'register' => $source->register, 'schema' => $source->schema],
			],
			'data' => (new ReportSeriesForecast(section: $section))->apply(data: $data, period: $period),
		];
	}//end resolvedSection()

	/**
	 * A section's data: counted over the audit trail or over stored objects, as its source says.
	 *
	 * @param ReportSectionRun                               $run  The section, its source and the period.
	 * @param array<string, array{within: int, groups: int}> $sets The sections rendered so far, by key; an object section reads them.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the source is the audit trail and no counter is wired.
	 *
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	private function sectionData(ReportSectionRun $run, array $sets): array {
		if ($run->source->type !== 'auditTrail') {
			return $this->objectData(run: $run, sets: $sets);
		}

		return ($this->auditTrail?->data(run: $run) ?? throw new InvalidArgumentException('The audit trail is not available as a report data source here'));
	}//end sectionData()

	/**
	 * A section counted over stored objects, its vocabulary rows labelled and a note when it counts an object under several values.
	 *
	 * @param ReportSectionRun                               $run  The section, its source and the period.
	 * @param array<string, array{within: int, groups: int}> $sets The sections rendered so far, by key.
	 *
	 * @return array<string, mixed>
	 */
	private function objectData(ReportSectionRun $run, array $sets): array {
		$data = $this->sectionQuery->data(source: $run->source, section: $run->section, period: $run->period, sets: $sets);
		if ($this->grouped->vocabulary !== null) {
			$data = $this->grouped->vocabulary->apply(source: $run->source, section: $run->section, data: $data);
		}

		if ($this->grouped->multiValue !== null && $this->grouped->multiValue->applies(source: $run->source, section: $run->section) === true) {
			$data['note'] = ReportMultiValueGroups::NOTE;
		}

		return $data;
	}//end objectData()

	/**
	 * Every period a section is counted over, in block order: the earlier years, the requested period,
	 * then the compared periods.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The requested period.
	 *
	 * @return array<int, ReportPeriod>
	 */
	private function sectionPeriods(array $section, ReportPeriod $period): array {
		return array_merge(
			$this->earlierPeriods(section: $section, period: $period),
			[$period],
			$this->comparedPeriods(section: $section, period: $period)
		);
	}//end sectionPeriods()

	/**
	 * A section's blocks in order: the earlier years, the requested period, then the compared periods.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod $period The requested period.
	 * @param array{widget: array<string, mixed>, data: array<string, mixed>} $current The section over the requested period.
	 *
	 * @return array<int, array{widget: array<string, mixed>, data: array<string, mixed>}>
	 */
	private function periodBlocks(array $template, array $section, ReportPeriod $period, array $current): array {
		$blocks = [];
		foreach ($this->earlierPeriods(section: $section, period: $period) as $earlier) {
			$blocks[] = $this->resolvedSection(template: $template, section: $section, period: $earlier);
		}

		$blocks[] = $current;
		foreach ($this->comparedPeriods(section: $section, period: $period) as $compared) {
			$blocks[] = $this->resolvedSection(template: $template, section: $section, period: $compared);
		}

		return $blocks;
	}//end periodBlocks()

	/**
	 * The years before the period a `years` section shows ahead of it, oldest first.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod $period The requested period.
	 *
	 * @return array<int, ReportPeriod>
	 */
	private function earlierPeriods(array $section, ReportPeriod $period): array {
		if (is_int($section['years'] ?? null) === false) {
			return [];
		}

		return array_slice($period->years(years: $section['years']), 0, -1);
	}//end earlierPeriods()

	/**
	 * The periods a section is compared with after the requested one: the previous period, then the previous year.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod $period The requested period.
	 *
	 * @return array<int, ReportPeriod>
	 */
	private function comparedPeriods(array $section, ReportPeriod $period): array {
		$compared = [];
		if (($section['compareWithPreviousPeriod'] ?? false) === true) {
			$compared[] = $period->previousPeriod();
		}

		if (($section['compareWithPreviousYear'] ?? false) === true) {
			$compared[] = $period->previousYear();
		}

		return $compared;
	}//end comparedPeriods()

	/**
	 * The report's own payload as the writers read it.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param ReportPeriod $period The period.
	 * @param array<int, array<string, mixed>> $widgets The section widgets.
	 *
	 * @return array<string, mixed>
	 */
	private function reportPayload(array $template, ReportPeriod $period, array $widgets): array {
		$branding = ($template['branding'] ?? []);
		$organisation = '';
		if (is_array($branding) === true) {
			$organisation = (string)($branding['organisation'] ?? '');
		}

		return [
			'titel' => trim(sprintf('%s %s', (string)($template['name'] ?? 'Report'), $period->label())),
			'beschrijving' => (string)($template['description'] ?? ''),
			'category' => $organisation,
			'generated' => (new DateTimeImmutable('now'))->format(DATE_ATOM),
			'widgets' => $widgets,
		];
	}//end reportPayload()
}//end class

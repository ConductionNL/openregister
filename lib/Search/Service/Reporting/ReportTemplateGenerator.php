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
 *               `orderBy` (`value` or `key`), `direction` (`asc`, `desc`)
 *               and `limit` keep the first N groups and sum the rest into
 *               one row labelled `other` (a label, or false to leave the
 *               rest out). Equal values keep a stable order by key. Top
 *               five subjects:
 *               `{"type": "grouped", "groupBy": "onderwerp", "orderBy":
 *               "value", "direction": "desc", "limit": 5, "other": "Overig"}`;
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
	public const SECTION_TYPES = ['total', 'grouped', 'series', 'metric', 'histogram', ReportAuditChainSection::TYPE, 'classify', 'rows', 'entries'];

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
	 * @param ReportRowSections $sectionQuery Counts each section with the caller's rights, conditions, classify and rows sections included.
	 * @param ReportRenderService $renderService Writes the report in the chosen format.
	 * @param ReportTemplateServices $services The audience check and the export package renderer, each optional; without an audience check
	 *                                         a template that names an audience is refused, without a renderer a package format is.
	 * @param ReportGroupedExtras $grouped Rolls a grouped section up along its tree, lists its whole vocabulary and notes values
	 *                                     counted twice; each is optional, and without the roll-up a `rollUp` is refused.
	 * @param ReportAuditChainSection|null $auditChain Verifies the audit-trail chain of an `audit-chain` section's objects;
	 *                                                 without it such a section is refused.
	 * @param ReportTrailSources $trails Counts a template whose data source is the audit trail or the search trail;
	 *                                   without a counter such a template is refused.
	 * @param ReportAuditTrailUse $trail  Logs the reads of a template with `logReads: true`; without a log such a template logs nothing.
	 */
	public function __construct(
		private readonly ReportRowSections $sectionQuery,
		private readonly ReportRenderService $renderService,
		private readonly ReportTemplateServices $services = new ReportTemplateServices(),
		private readonly ReportGroupedExtras $grouped = new ReportGroupedExtras(),
		private readonly ?ReportAuditChainSection $auditChain = null,
		private readonly ReportTrailSources $trails = new ReportTrailSources(),
		private readonly ReportAuditTrailUse $trail = new ReportAuditTrailUse(),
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
		$this->services->assertAudience(template: $template);
		if (array_key_exists('fiscalYearStart', $template) === true) {
			new ReportFiscalYear(startMonth: (int)$template['fiscalYearStart']);
		}

		// Checked before anything is read, like the sections.
		$this->trail->reads?->wanted(template: $template);
		if (in_array($format, ReportExportPackageRender::FORMATS, true) === true) {
			$render  = $this->services->packageRender(format: $format);
			$package = $render($template, $period);
			// The package hands over the data source's objects, so their reads are logged too.
			$this->trail->reads?->recordPackage(template: $template, period: $period);
			return $package;
		}

		$resolved = $this->resolvedSections(template: $template, period: $period);
		$this->trail->reads?->recordRender(template: $template, period: $period);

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
		if ((new ReportSectionPeriods())->listsMissingKeys(section: $section) === true) {
			$previous = $this->resolvedSection(template: $run['template'], section: $section, period: $run['period']->previousPeriod());
			return [self::withMissingKeys(current: $current, previous: $previous)];
		}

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
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRollUpSection::config() refuses a malformed `rollUp` before anything is read.
	 */
	private function sections(array $template): array {
		$sections = ($template['sections'] ?? null);
		if (is_array($sections) === false || $sections === []) {
			throw new InvalidArgumentException('A report template MUST carry a non-empty `sections` array.');
		}

		foreach ($sections as $index => $section) {
			$this->assertSection(section: $section, index: $index);
			$this->assertColumnBy(section: $section, index: $index);
			(new ReportSectionPeriods(mostYears: self::MAX_YEARS))->assertYears(section: $section, index: $index);
			(new ReportCarriedFigures(section: (array) $section))->assertValid(index: $index);
			ReportDateWindow::assertSection(template: $template, section: $section);
			ReportRollUpSection::config(section: $section);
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
	 */
	private function assertSection(mixed $section, int|string $index): void {
		$type    = self::typeOf(section: $section);
		$section = (array) $section;
		if (in_array(needle: $type, haystack: self::SECTION_TYPES, strict: true) === false) {
			throw new InvalidArgumentException(
				sprintf('Section %s MUST have a type of: %s', (string)$index, implode(', ', self::SECTION_TYPES))
			);
		}

		if ($type === 'grouped') {
			$this->assertGroupedSection(section: $section, index: $index);
		}

		// Parsed before anything is read, so a typo is a 400 rather than half a report.
		$this->sectionQuery->assertConfig(section: $section);
		(new ReportDistribution())->assertHistogram(section: $section);
	}//end assertSection()

	/**
	 * A section's type: `grouped` when it names none, empty when the section is not a map.
	 *
	 * @param mixed $section The section.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
	 */
	private static function typeOf(mixed $section): string {
		if (is_array($section) === false) {
			return '';
		}

		return (string)($section['type'] ?? 'grouped');
	}//end typeOf()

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
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-must-support-several-metrics
	 */
	private function assertGroupedSection(array $section, int|string $index): void {
		if (is_string($section['groupBy'] ?? null) === false) {
			throw new InvalidArgumentException(sprintf('Grouped section %s MUST name `groupBy`', (string)$index));
		}

		$this->sectionQuery->assertGrouped(section: $section, index: $index);
	}//end assertGroupedSection()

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
		$taken = ['', ($section['groupBy'] ?? null)];

		return ($grouped === true && is_string($columnBy) === true && in_array(needle: $columnBy, haystack: $taken, strict: true) === false);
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
		// A section counted without a date window is not limited to the period, so it names none:
		// the same date property its counts are narrowed on.
		$parts = [];
		if ($source->dateField !== ReportDateWindow::NONE) {
			$parts[] = $period->label();
		}

		if (($data['note'] ?? null) === ReportMultiValueGroups::NOTE) {
			$parts[] = ReportMultiValueGroups::NOTE;
		}

		$widget = (new ReportSectionWidget())->head(section: $section, source: $source);
		$widget['subtitle'] = implode(separator: ' · ', array: array_filter($parts, static fn (string $part): bool => $part !== ''));
		return ['widget' => $widget, 'data' => (new ReportSeriesForecast(section: $section))->apply(data: $data, period: $period)];
	}//end resolvedSection()

	/**
	 * A section's data: counted over the audit trail or over stored objects, as its source says.
	 *
	 * @param ReportSectionRun                               $run  The section, its source and the period.
	 * @param array<string, array{within: int, groups: int}> $sets The sections rendered so far, by key; an object section reads them.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the source is a trail and no counter for it is wired, or an object section lists entries.
	 *
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	private function sectionData(ReportSectionRun $run, array $sets): array {
		if ($run->source->type === 'objects') {
			$run->assertCountsObjects();
			return $this->objectData(run: $run, sets: $sets);
		}

		return $this->trails->data(run: $run);
	}//end sectionData()

	/**
	 * A section counted over stored objects, rolled up or its vocabulary rows labelled, and a note when it counts an object under several values.
	 *
	 * @param ReportSectionRun                               $run  The section, its source and the period.
	 * @param array<string, array{within: int, groups: int}> $sets The sections rendered so far, by key.
	 *
	 * @return array<string, mixed>
	 */
	private function objectData(ReportSectionRun $run, array $sets): array {
		$shaping = new ReportGroupShaping(grouped: $this->grouped);
		$counted = $shaping->countedSection(section: $run->section);
		$scope   = $this->sectionQuery->scopeFor(source: $run->source, period: $run->period)->withSets(sets: $sets);
		$data    = $this->sectionQuery->data(scope: $scope, section: $counted);

		return $shaping->apply(shape: ['source' => $run->source, 'section' => $run->section, 'data' => $data]);
	}//end objectData()

	/**
	 * A section's blocks in order: the earlier years, the requested period, then the compared periods; a `carry` feeds
	 * each of the first ones into the next, and `flags` add their columns to every block.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod $period The requested period.
	 * @param array{widget: array<string, mixed>, data: array<string, mixed>} $current The section over the requested period.
	 *
	 * @return array<int, array{widget: array<string, mixed>, data: array<string, mixed>}>
	 */
	private function periodBlocks(array $template, array $section, ReportPeriod $period, array $current): array {
		$blocks  = [];
		$periods = new ReportSectionPeriods();
		foreach ($periods->earlier(section: $section, period: $period) as $earlier) {
			$block    = $this->resolvedSection(template: $template, section: $section, period: $earlier);
			$blocks[] = self::marked(block: $block, comparison: ReportSectionPeriods::EARLIER_YEAR);
		}

		$blocks[] = $current;
		$chained  = count($blocks);
		foreach ($periods->comparisons(section: $section, period: $period) as $comparison => $compared) {
			$block    = $this->resolvedSection(template: $template, section: $section, period: $compared);
			$blocks[] = self::marked(block: $block, comparison: $comparison);
		}

		return (new ReportCarriedFigures(section: $section))->apply(blocks: $blocks, chained: $chained);
	}//end periodBlocks()

	/**
	 * A resolved block marked with the comparison it is.
	 *
	 * @param array{widget: array<string, mixed>, data: array<string, mixed>} $block      The resolved block.
	 * @param string                                                          $comparison The comparison.
	 *
	 * @return array{widget: array<string, mixed>, data: array<string, mixed>}
	 */
	private static function marked(array $block, string $comparison): array {
		$block['widget']['comparison'] = $comparison;
		return $block;
	}//end marked()

	/**
	 * The section over the period, holding only the group keys counted in the previous period and not in the period.
	 *
	 * @param array{widget: array<string, mixed>, data: array<string, mixed>} $current  The section over the requested period.
	 * @param array{widget: array<string, mixed>, data: array<string, mixed>} $previous The section over the previous period.
	 *
	 * @return array{widget: array<string, mixed>, data: array<string, mixed>}
	 *
	 * @spec openspec/changes/report-condition-now-and-missing-keys/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-can-list-the-keys-missing-from-the-period
	 */
	private static function withMissingKeys(array $current, array $previous): array {
		$current['data']['groups'] = (new ReportSectionPeriods())->missingFromPeriod(
			current: ($current['data']['groups'] ?? []),
			previous: ($previous['data']['groups'] ?? [])
		);

		return $current;
	}//end withMissingKeys()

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
			'title' => trim(sprintf('%s %s', (string)($template['name'] ?? 'Report'), $period->label())),
			'description' => (string)($template['description'] ?? ''),
			'category' => $organisation,
			'generated' => (new DateTimeImmutable('now'))->format(DATE_ATOM),
			'widgets' => $widgets,
		];
	}//end reportPayload()
}//end class

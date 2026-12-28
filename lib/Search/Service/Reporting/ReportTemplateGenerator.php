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
	public const SECTION_TYPES = ['total', 'grouped', 'series', 'metric'];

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
	 * @param ReportSectionQuery  $sectionQuery  Counts each section with the caller's rights.
	 * @param ReportRenderService $renderService Writes the report in the chosen format.
	 * @param ReportTemplateAudience|null $audience Decides who may render a template that names an audience; without it such a template is refused.
	 * @param ReportVocabularyRows|null $vocabulary Lists every value of a grouped section's vocabulary, labelled; without it `vocabulary` is not read.
	 * @param ReportMultiValueGroups|null $multiValue Says when a grouped section counts an object under several values; without it no note is added.
	 */
	public function __construct(
		private readonly ReportSectionQuery $sectionQuery,
		private readonly ReportRenderService $renderService,
		private readonly ?ReportTemplateAudience $audience = null,
		private readonly ?ReportVocabularyRows $vocabulary = null,
		private readonly ?ReportMultiValueGroups $multiValue = null,
	) {
	}//end __construct()

	/**
	 * Generate a report from a template over a period.
	 *
	 * @param array<string, mixed> $template The template object's data.
	 * @param ReportPeriod         $period   The period, both bounds inclusive dates.
	 * @param string               $format   One of `ReportRenderService::FORMATS`.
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

		$resolved = $this->resolvedWidgets(template: $template, period: $period);
		$content  = new ReportContent(
			dashboard: $this->reportPayload(template: $template, period: $period, widgets: array_column($resolved, 'widget')),
			resolvedWidgets: $resolved
		);

		return $this->renderService->renderContent(content: $content, format: $format);
	}//end generate()

	/**
	 * Every section's widgets in the template's order, each section computed
	 * after the section its `within` names and limited to that section's groups.
	 *
	 * @param array<string, mixed> $template The template object's data.
	 * @param ReportPeriod         $period   The period.
	 *
	 * @return list<array<string, mixed>> The resolved widgets.
	 *
	 * @throws InvalidArgumentException When a section is invalid.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	private function resolvedWidgets(array $template, ReportPeriod $period): array {
		$sections   = $this->sections(template: $template);
		$within     = new ReportSectionWithin();
		$memory     = new ReportSectionMemory(within: $within);
		$byPosition = [];
		foreach ($within->computingOrder(sections: $sections) as $position) {
			$placed = ['template' => $template, 'section' => $sections[$position]];
			$byPosition[$position] = $this->sectionWidgets(placed: $placed, period: $period, memory: $memory);
		}

		ksort($byPosition);
		return array_merge(...array_values($byPosition));
	}//end resolvedWidgets()

	/**
	 * One section's widgets: the section limited to its `within` section's groups, between its period blocks.
	 *
	 * @param array{template: array<string, mixed>, section: array<string, mixed>} $placed The section and the template it sits in.
	 * @param ReportPeriod                                                          $period The period.
	 * @param ReportSectionMemory                                                   $memory The groups of the sections so far; this one is added.
	 *
	 * @return list<array<string, mixed>> The earlier-period blocks, the section, then the compared-period blocks.
	 *
	 * @throws InvalidArgumentException When the section is invalid.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	private function sectionWidgets(array $placed, ReportPeriod $period, ReportSectionMemory $memory): array {
		$current = $this->resolvedSection(placed: $placed, period: $period, sets: $memory->sets());
		$current = $memory->limit(section: $placed['section'], current: $current);
		$memory->record(section: $placed['section'], current: $current);
		$around = $this->periodBlocks(placed: $placed, period: $period);
		return array_merge($around['earlier'], [$current], $around['compared']);
	}//end sectionWidgets()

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
		}

		return array_values($sections);
	}//end sections()

	/**
	 * Refuse a section without a known type or the field its type needs.
	 *
	 * @param mixed      $section The section.
	 * @param int|string $index   Its position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section is malformed.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportMetricLevel::thresholds() is a stateless validator over its argument; there is nothing to inject.
	 */
	private function assertSection(mixed $section, int|string $index): void {
		$type = self::sectionType(section: $section);
		if (in_array(needle: $type, haystack: self::SECTION_TYPES, strict: true) === false) {
			throw new InvalidArgumentException(
				sprintf('Section %s MUST have a type of: %s', (string)$index, implode(', ', self::SECTION_TYPES))
			);
		}

		if ($type === 'grouped' && is_string($section['groupBy'] ?? null) === false) {
			throw new InvalidArgumentException(sprintf('Grouped section %s MUST name `groupBy`', (string)$index));
		}

		if ($type === 'metric') {
			// Parsed before anything is read, so a typo is a 400 rather than half a report.
			new ReportMetricExpression(expression: (string)($section['expression'] ?? ''));
			ReportMetricLevel::thresholds(thresholds: ($section['thresholds'] ?? []));
		}
	}//end assertSection()

	/**
	 * A section's type; `grouped` when it names none, '' when it is no object.
	 *
	 * @param mixed $section The section.
	 *
	 * @return string The type.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private static function sectionType(mixed $section): string {
		if (is_array($section) === false) {
			return '';
		}

		return (string)($section['type'] ?? 'grouped');
	}//end sectionType()

	/**
	 * Refuse a `years` that is not a whole number from 1 to `MAX_YEARS`.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param int|string           $index   Its position, for the message.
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
	 * @param int|string           $index   Its position, for the message.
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
	 * @param array{template: array<string, mixed>, section: array<string, mixed>} $placed The section and the template it sits in.
	 * @param ReportPeriod                                                          $period The period.
	 * @param array<string, array{within: int, groups: int}>                        $sets   The sections rendered so far, by key.
	 *
	 * @return array{widget: array<string, mixed>, data: array<string, mixed>}
	 */
	private function resolvedSection(array $placed, ReportPeriod $period, array $sets=[]): array {
		$section = $placed['section'];
		$source  = new ReportSectionSource(template: $placed['template'], section: $section);
		$data = $this->sectionQuery->data(source: $source, section: $section, period: $period, sets: $sets);
		if ($this->vocabulary !== null) {
			$data = $this->vocabulary->apply(source: $source, section: $section, data: $data);
		}

		$subtitle = $period->label();
		if ($this->multiValue !== null && $this->multiValue->applies(source: $source, section: $section) === true) {
			$data['note'] = ReportMultiValueGroups::NOTE;
			$subtitle    .= ' · ' . ReportMultiValueGroups::NOTE;
		}

		$widget = ['title' => (string)($section['title'] ?? $section['key'] ?? ''), 'subtitle' => $subtitle];

		return ['widget' => $widget + $this->widgetSource(source: $source, section: $section), 'data' => $data];
	}//end resolvedSection()

	/**
	 * The part of a section's widget that says what it shows and where its data comes from.
	 *
	 * @param ReportSectionSource  $source  The register and schema the section reads.
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array{type: string, dataSource: array{mode: string, register: mixed, schema: mixed}}
	 */
	private function widgetSource(ReportSectionSource $source, array $section): array {
		return [
			'type' => (string)($section['type'] ?? 'grouped'),
			'dataSource' => ['mode' => 'aggregation', 'register' => $source->register, 'schema' => $source->schema],
		];
	}//end widgetSource()






	/**
	 * A section's blocks around the requested period: the earlier years, oldest first, and the compared periods.
	 *
	 * The caller puts the section over the requested period between the two.
	 *
	 * @param array{template: array<string, mixed>, section: array<string, mixed>} $placed The section and the template it sits in.
	 * @param ReportPeriod                                                          $period The requested period.
	 *
	 * @return array{earlier: list<array<string, mixed>>, compared: list<array<string, mixed>>} Each block as a widget and its data.
	 */
	private function periodBlocks(array $placed, ReportPeriod $period): array {
		$blocks = ['earlier' => [], 'compared' => []];
		foreach ($this->earlierPeriods(section: $placed['section'], period: $period) as $earlier) {
			$blocks['earlier'][] = $this->resolvedSection(placed: $placed, period: $earlier);
		}

		foreach ($this->comparedPeriods(section: $placed['section'], period: $period) as $compared) {
			$blocks['compared'][] = $this->resolvedSection(placed: $placed, period: $compared);
		}

		return $blocks;
	}//end periodBlocks()

	/**
	 * The years before the period a `years` section shows ahead of it, oldest first.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The requested period.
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
	 * @param ReportPeriod         $period  The requested period.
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
	 * @param array<string, mixed>             $template The template.
	 * @param ReportPeriod                     $period   The period.
	 * @param array<int, array<string, mixed>> $widgets  The section widgets.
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

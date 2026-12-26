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
 * over the period one year earlier. Sections run with the caller's rights:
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
	 * @param ReportReadLog|null          $readLog  Logs the counted objects of a template with `logReads: true`.
	 * @param ReportTemplateAudience|null $audience Decides who may render a template that names an audience; without it such a template is refused.
	 */
	public function __construct(
		private readonly ReportSectionQuery $sectionQuery,
		private readonly ReportRenderService $renderService,
		private readonly ?ReportReadLog $readLog = null,
		private readonly ?ReportTemplateAudience $audience = null,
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
	 */
	public function generate(array $template, ReportPeriod $period, string $format): array {
		$this->assertAudience(template: $template);
		// Checked before anything is read, like the sections.
		$logReads = self::logsReads(template: $template);
		$resolved = $this->resolvedSections(template: $template, period: $period);
		if ($logReads === true) {
			$this->readLog?->record(template: $template, counted: $this->countedSources(template: $template, period: $period));
		}

		$content = new ReportContent(
			dashboard: $this->reportPayload(template: $template, period: $period, widgets: array_column($resolved, 'widget')),
			resolvedWidgets: $resolved
		);

		return $this->renderService->renderContent(content: $content, format: $format);
	}//end generate()

	/**
	 * Every section resolved over the period in template order, each compared section followed by its
	 * previous year. Sections are computed in dependency order, so a `within` section sees the keys of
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
		$byPosition = [];
		$keys       = new ReportSectionKeys();
		foreach ($keys->order(sections: $sections) as $position) {
			$section = $sections[$position];
			$current = $this->resolvedSection(template: $template, section: $section, period: $period, sets: $keys->sets());
			$byPosition[$position] = [$keys->track(section: $section, current: $current)];
			if (($section['compareWithPreviousYear'] ?? false) === true) {
				$byPosition[$position][] = $this->resolvedSection(template: $template, section: $section, period: $period->previousYear());
			}
		}

		ksort($byPosition);
		return array_merge(...array_values($byPosition));
	}//end resolvedSections()

	/**
	 * The source and period of every count a render makes, a compared section's previous year included,
	 * for the read log.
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
			$source    = new ReportSectionSource(template: $template, section: $section);
			$counted[] = [$source, $period];
			if (($section['compareWithPreviousYear'] ?? false) === true) {
				$counted[] = [$source, $period->previousYear()];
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
		}

		return array_values($sections);
	}//end sections()

	/**
	 * Whether a template asks for its reads to be logged, checked before anything is read.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return bool True for `logReads: true`; false when the option is absent or false.
	 *
	 * @throws InvalidArgumentException When `logReads` is set to anything but a boolean.
	 */
	private static function logsReads(array $template): bool {
		$option = ($template['logReads'] ?? false);
		if (is_bool($option) === false) {
			throw new InvalidArgumentException('A report template\'s `logReads` MUST be true or false.');
		}

		return $option;
	}//end logsReads()

	/**
	 * Refuse a section without a known type or the field its type needs.
	 *
	 * @param mixed      $section The section.
	 * @param int|string $index   Its position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section is malformed.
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

		if ($type === 'grouped' && is_string($section['groupBy'] ?? null) === false) {
			throw new InvalidArgumentException(sprintf('Grouped section %s MUST name `groupBy`', (string)$index));
		}

		if ($type === 'metric') {
			// Parsed before anything is read, so a typo is a 400 rather than half a report.
			$this->sectionQuery->assertMetric(section: $section);
		}
	}//end assertSection()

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
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $section  The section.
	 * @param ReportPeriod         $period   The period.
	 * @param array<string, array{within: int, groups: int}> $sets The sections rendered so far, by key.
	 *
	 * @return array{widget: array<string, mixed>, data: array<string, mixed>}
	 */
	private function resolvedSection(array $template, array $section, ReportPeriod $period, array $sets=[]): array {
		$source = new ReportSectionSource(template: $template, section: $section);
		$data = $this->sectionQuery->data(source: $source, section: $section, period: $period, sets: $sets);

		return [
			'widget' => [
				'title' => (string)($section['title'] ?? $section['key'] ?? ''),
				'subtitle' => $period->label(),
				'type' => (string)($section['type'] ?? 'grouped'),
				'dataSource' => ['mode' => 'aggregation', 'register' => $source->register, 'schema' => $source->schema],
			],
			'data' => $data,
		];
	}//end resolvedSection()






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

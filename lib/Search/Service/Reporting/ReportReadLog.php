<?php

/**
 * The read trail of one report render.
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
 * @spec openspec/changes/report-read-logging/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\ReadRecorderInterface;

/**
 * Writes one `read` audit entry per object a template's render counted.
 *
 * The section query calls it for a template with `logReads: true`. The entries are deferred:
 * each is built at the render, attributed to the user who rendered it, and
 * all are written in one go when the request ends. An object that two
 * sections count is logged once per render. Each entry names the template in
 * its result summary, which the hash chain covers when the entry is written.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportReadLog {
	/**
	 * Constructor.
	 *
	 * @param ReportRowReader       $rows  Reads a section's matching objects with the caller's rights.
	 * @param ReadRecorderInterface $reads Builds the read entries and writes them when the request ends.
	 */
	public function __construct(
		private readonly ReportRowReader $rows,
		private readonly ReadRecorderInterface $reads,
	) {
	}//end __construct()

	/**
	 * Whether a template asks for its reads to be logged; checked before anything is read.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return bool
	 *
	 * @throws InvalidArgumentException When `logReads` is set to anything but true or false.
	 *
	 * @spec openspec/changes/report-read-logging/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function wanted(array $template): bool {
		$option = ($template['logReads'] ?? false);
		if (is_bool($option) === false) {
			throw new InvalidArgumentException('A report template\'s `logReads` MUST be true or false.');
		}

		return $option;
	}//end wanted()

	/**
	 * Log a read of every object the render counted, once per object, when the template asks for it.
	 *
	 * @param array<string, mixed>                                       $template The template.
	 * @param array<int, array{0: ReportSectionSource, 1: ReportPeriod}> $counted  Each section source with the period it counted.
	 *
	 * @return int The number of objects logged.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read a section's schema.
	 *
	 * @spec openspec/changes/report-read-logging/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function record(array $template, array $counted): int {
		if ($this->wanted(template: $template) === false) {
			return 0;
		}

		return $this->logged(template: $template, counted: $counted);
	}//end record()

	/**
	 * Log the objects one render of a template counted, when the template asks for it.
	 *
	 * @param array<string, mixed> $template The template, its sections already checked by the generator.
	 * @param ReportPeriod         $period   The requested period.
	 *
	 * @return int The number of objects logged; 0 when the template does not ask for it.
	 *
	 * @throws InvalidArgumentException When `logReads` is not a boolean.
	 *
	 * @spec openspec/changes/report-read-logging/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function recordRender(array $template, ReportPeriod $period): int {
		if ($this->wanted(template: $template) === false) {
			return 0;
		}

		return $this->logged(template: $template, counted: $this->passes(template: $template, period: $period));
	}//end recordRender()

	/**
	 * Log the objects an export package of a template hands over, when the template asks for it: the
	 * template's data source over the requested period, once per object.
	 *
	 * @param array<string, mixed> $template The template, with its `dataSource`.
	 * @param ReportPeriod         $period   The requested period.
	 *
	 * @return int The number of objects logged; 0 when the template does not ask for it.
	 *
	 * @throws InvalidArgumentException When `logReads` is not a boolean.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the data source's schema.
	 *
	 * @spec openspec/changes/report-read-logging/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function recordPackage(array $template, ReportPeriod $period): int {
		if ($this->wanted(template: $template) === false) {
			return 0;
		}

		$source = new ReportSectionSource(template: $template, section: []);

		return $this->logged(template: $template, counted: [[$source, $period]]);
	}//end recordPackage()

	/**
	 * The source and period of every count a render makes over stored objects: each section over
	 * its earlier years, the requested period and its compared periods. An audit-trail section counts
	 * trail entries, not objects, so it has no object reads to log and is left out.
	 *
	 * @param array<string, mixed> $template The template, its sections already checked by the generator.
	 * @param ReportPeriod         $period   The requested period.
	 *
	 * @return list<array{0: ReportSectionSource, 1: ReportPeriod}>
	 *
	 * @spec openspec/changes/report-read-logging/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function passes(array $template, ReportPeriod $period): array {
		$counted = [];
		foreach (array_values((array) ($template['sections'] ?? [])) as $section) {
			$source = new ReportSectionSource(template: $template, section: $section);
			if ($source->type !== 'objects') {
				continue;
			}

			foreach (self::periodsOf(section: $section, period: $period) as $counts) {
				$counted[] = [$source, $counts];
			}
		}

		return $counted;
	}//end passes()

	/**
	 * The periods one section counts: its earlier years, the requested period and its compared periods,
	 * exactly as the generator lays them out.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The requested period.
	 *
	 * @return list<ReportPeriod>
	 */
	private static function periodsOf(array $section, ReportPeriod $period): array {
		$periods = new ReportSectionPeriods();

		return array_values(
			array_merge(
				$periods->earlier(section: $section, period: $period),
				[$period],
				$periods->compared(section: $section, period: $period)
			)
		);
	}//end periodsOf()

	/**
	 * Defer a read entry for every object the counted sections read, once per object.
	 *
	 * @param array<string, mixed>                                $template The template.
	 * @param list<array{0: ReportSectionSource, 1: ReportPeriod}> $counted  Each section source with the period it counted.
	 *
	 * @return int The number of objects logged.
	 */
	private function logged(array $template, array $counted): int {
		$name = self::templateName(template: $template);
		$seen = [];
		foreach ($counted as $count) {
			foreach ($this->objectsOf(count: $count) as $object) {
				$key = (string)($object->getUuid() ?? $object->getId());
				if (isset($seen[$key]) === false) {
					$seen[$key] = true;
					// Added to the summary, never in its place: the attributions already sealed the purpose,
					// token, organisation and acting agent in it.
					$entry = $this->reads->deferRead(object: $object);
					$entry->setResultSummary(array_merge(($entry->getResultSummary() ?? []), ['reportTemplate' => $name]));
				}
			}
		}

		return count($seen);
	}//end logged()

	/**
	 * The objects one counted section read over its period, with the caller's rights.
	 *
	 * @param array{0: ReportSectionSource, 1: ReportPeriod} $count The section source and the period it counted.
	 *
	 * @return iterable<int, \OCA\OpenRegister\Db\ObjectEntity>
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the section's schema.
	 */
	private function objectsOf(array $count): iterable {
		[$source, $period] = $count;
		$pair = $this->rows->pair(registerRef: $source->register, schemaRef: $source->schema);

		return $this->rows->entities(pair: $pair, filter: $period->narrow(filter: $source->filter, field: $source->dateField));
	}//end objectsOf()

	/**
	 * The name the read entries give the template: its id, uuid, slug or title.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return string The first of those it carries, or an empty string.
	 */
	private static function templateName(array $template): string {
		foreach (['id', 'uuid', 'slug', 'title', 'name'] as $key) {
			$value = ($template[$key] ?? null);
			if ((is_string($value) === true && $value !== '') || is_int($value) === true) {
				return (string)$value;
			}
		}

		return '';
	}//end templateName()
}//end class

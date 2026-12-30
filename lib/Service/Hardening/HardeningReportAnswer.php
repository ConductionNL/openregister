<?php

/**
 * The hardening route's answer, read from the hardening-report template through the report engine.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hardening
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/hardening-report-engine-template/specs/instance-hardening/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Hardening;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;

/**
 * Builds `{generated, meetsAllFloors, failing, controls, observed}` from the template's `controls` and `failing` sections.
 *
 * The figures come from the engine; `observed` is posture detail, not a figure,
 * so it is read from the hardening service as before.
 *
 * @spec openspec/changes/hardening-report-engine-template/specs/instance-hardening/spec.md
 */
class HardeningReportAnswer {
	/**
	 * Constructor.
	 *
	 * @param ReportHardeningControls $controls  The engine's hardeningControls data source.
	 * @param HardeningReportServiceInterface $hardening Reads the platform observations.
	 */
	public function __construct(
		private readonly ReportHardeningControls $controls,
		private readonly HardeningReportServiceInterface $hardening,
	) {
	}//end __construct()

	/**
	 * The route's answer for a hardening-report template.
	 *
	 * @param array<string, mixed> $template The template object's data.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the template has no `controls` or no `failing` rows section.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the reader is not an administrator.
	 *
	 * @spec openspec/changes/hardening-report-engine-template/specs/instance-hardening/spec.md
	 */
	public function answer(array $template): array {
		$sections = array_column(($template['sections'] ?? []), null, 'key');
		$controls = $this->keyedRows(template: $template, section: ($sections['controls'] ?? null));
		$failing  = array_column($this->keyedRows(template: $template, section: ($sections['failing'] ?? null)), 'id');

		return [
			'generated' => (new DateTimeImmutable())->format(DATE_ATOM),
			'meetsAllFloors' => ($failing === []),
			'failing' => $failing,
			'controls' => $controls,
			'observed' => $this->hardening->observed(),
		];
	}//end answer()

	/**
	 * A rows section rendered by the engine, each row keyed by field again; an empty `note` is left out as the report did.
	 *
	 * @param array<string, mixed>      $template The template.
	 * @param array<string, mixed>|null $section  The section.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When the section is missing.
	 */
	private function keyedRows(array $template, ?array $section): array {
		if ($section === null) {
			throw new InvalidArgumentException('The hardening-report template MUST have a `controls` and a `failing` rows section');
		}

		$run = new ReportSectionRun(
			source: new ReportSectionSource(template: $template, section: $section),
			section: $section,
			period: new ReportPeriod(from: '1970-01-01', to: '1970-01-01'),
		);

		return array_map(
			static fn (array $values): array => self::keyed(values: $values),
			$this->controls->data(run: $run)['table']['rows']
		);
	}//end keyedRows()

	/**
	 * One rendered row keyed by field again; an empty `note` is left out as the report did.
	 *
	 * @param array<int, mixed> $values The row's values in ROW_FIELDS order.
	 *
	 * @return array<string, mixed>
	 */
	private static function keyed(array $values): array {
		$row = array_combine(ReportHardeningControls::ROW_FIELDS, $values);
		if ($row['note'] === '') {
			unset($row['note']);
		}

		return $row;
	}//end keyed()
}//end class

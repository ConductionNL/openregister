<?php

/**
 * Stores a report run's figures as an object in the template's result schema.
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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;

/**
 * A template's optional `result` block (`register`, `schema`; the register
 * defaults to the data source's) makes every run store one object holding
 * the template, the period, the parameters, the format and each section's
 * figures. The figures are copied, so later data changes leave a stored
 * result as it was. The object is saved with the caller's rights.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportResultStore {
	/**
	 * Constructor.
	 *
	 * @param ObjectService $objects Saves the result object with the caller's rights.
	 */
	public function __construct(
		private readonly ObjectService $objects,
	) {
	}//end __construct()

	/**
	 * Where the template stores its results, or null when it stores none.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return array{register: string, schema: string}|null
	 *
	 * @throws InvalidArgumentException When `result` is present but names no schema or no register.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function target(array $template): ?array {
		if (array_key_exists('result', $template) === false || $template['result'] === null) {
			return null;
		}

		$result = $template['result'];
		$register = self::registerOf(template: $template);
		if (is_array($result) === false || is_string($result['schema'] ?? null) === false || trim($result['schema']) === '' || trim($register) === '') {
			throw new InvalidArgumentException('A report template\'s `result` MUST name a `schema` (and a `register` when the data source has none).');
		}

		return ['register' => $register, 'schema' => $result['schema']];
	}//end target()

	/**
	 * The register of the result: the `result` block's own, else the data source's.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return string The register reference, empty when neither names one.
	 */
	private static function registerOf(array $template): string {
		$result = $template['result'];
		if (is_array($result) === true && is_string($result['register'] ?? null) === true) {
			return $result['register'];
		}

		$source = ($template['dataSource'] ?? []);
		if (is_array($source) === true) {
			return (string)($source['register'] ?? '');
		}

		return '';
	}//end registerOf()

	/**
	 * Store one run's figures when the template asks for it.
	 *
	 * @param array<string, mixed>             $template The template.
	 * @param ReportPeriod                     $period   The period of the run.
	 * @param string                           $format   The format the run is written in.
	 * @param array<int, array<string, mixed>> $resolved The resolved sections (`widget`, `data`).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function store(array $template, ReportPeriod $period, string $format, array $resolved): void {
		$target = $this->target(template: $template);
		if ($target === null) {
			return;
		}

		$this->objects->saveObject(
			object: self::resultObject(template: $template, period: $period, format: $format, resolved: $resolved),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $target['register'], schema: $target['schema']))
		);
	}//end store()

	/**
	 * The stored object: template, period, parameters, format, figures and moment.
	 *
	 * @param array<string, mixed>             $template The template.
	 * @param ReportPeriod                     $period   The period.
	 * @param string                           $format   The format.
	 * @param array<int, array<string, mixed>> $resolved The resolved sections.
	 *
	 * @return array<string, mixed>
	 */
	private static function resultObject(array $template, ReportPeriod $period, string $format, array $resolved): array {
		$figures = [];
		foreach ($resolved as $section) {
			$widget = ($section['widget'] ?? []);
			$figures[] = [
				'title' => (string)($widget['title'] ?? ''),
				'type' => (string)($widget['type'] ?? ''),
				'period' => (string)($widget['subtitle'] ?? ''),
				'groups' => ($section['data']['groups'] ?? []),
			];
		}

		$parameters = ($template['parameters'] ?? []);
		if (is_array($parameters) === false) {
			$parameters = [];
		}

		return [
			'template' => ['id' => (string)($template['id'] ?? $template['uuid'] ?? ''), 'name' => (string)($template['name'] ?? '')],
			'period' => ['from' => $period->from, 'to' => $period->to, 'label' => $period->label()],
			'parameters' => $parameters,
			'format' => $format,
			'figures' => $figures,
			'generated' => (new DateTimeImmutable('now'))->format(DATE_ATOM),
		];
	}//end resultObject()
}//end class

<?php

/**
 * OpenRegister QualityStatisticsReport
 *
 * Answers the quality statistics route by rendering the `quality-statistics` report template on the engine.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Quality;

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolver;

/**
 * The stats route's response, read from the engine's json render of `quality-statistics`.
 *
 * The template is found inside its own register (`report-templates`) by slug, so an object
 * with the same slug in another register is never picked. The schema's own thresholds
 * (`x-openregister-quality.thresholds`) are bound as the template's `goodThreshold` and
 * `fairThreshold`; a schema without them uses the template's defaults. The period is all
 * time: the engine requires one and narrows on the creation date.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Quality
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */
final class QualityStatisticsReport {
	/**
	 * The template's slug.
	 *
	 * @var string
	 */
	public const TEMPLATE = 'quality-statistics';

	/**
	 * The register and schema that hold the report templates.
	 *
	 * @var string
	 */
	public const TEMPLATES = 'report-templates';

	/**
	 * The first day of the all-time period.
	 *
	 * @var string
	 */
	private const FIRST_DAY = '1970-01-01';

	/**
	 * Resolves a register and a schema inside it.
	 *
	 * @var RegisterScopedSchemaResolver
	 */
	private readonly RegisterScopedSchemaResolver $pairs;

	/**
	 * Constructor.
	 *
	 * @param QualityScopeMappers        $mappers   Schema and register lookups.
	 * @param MagicObjectFinderInterface $objects   Finds the template object.
	 * @param ReportTemplateGenerator    $generator Renders the template.
	 * @param QualityStatisticsDocument  $document  Maps the json document to the route's shape.
	 *
	 * @return void
	 */
	public function __construct(
		QualityScopeMappers $mappers,
		private readonly MagicObjectFinderInterface $objects,
		private readonly ReportTemplateGenerator $generator,
		private readonly QualityStatisticsDocument $document = new QualityStatisticsDocument(),
	) {
		$this->pairs = new RegisterScopedSchemaResolver(
			registerMapper: $mappers->registerMapper,
			schemaMapper: $mappers->schemaMapper
		);
	}//end __construct()

	/**
	 * The quality statistics of one schema: average, per-status buckets, histogram and total.
	 *
	 * @param string            $register The register reference.
	 * @param string            $schema   The schema reference.
	 * @param DateTimeImmutable $today    The last day of the period.
	 *
	 * @return array{average: float|null, total: int, buckets: array<string, int>, histogram: list<array{min: float, max: float, count: int}>}
	 *
	 * @throws \RuntimeException When the register, the schema or the template does not exist.
	 *
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	public function statisticsFor(string $register, string $schema, DateTimeImmutable $today): array {
		$values = array_merge(
			['register' => $register, 'schema' => $schema],
			$this->thresholds(register: $register, schema: $schema)
		);
		$template = (new ReportParameters())->bind(template: $this->template(), values: $values);
		$rendered = $this->generator->generate(
			template: $template,
			period: new ReportPeriod(from: self::FIRST_DAY, to: $today->format('Y-m-d')),
			format: 'json'
		);

		$document = json_decode((string)$rendered['bytes'], true, 512, JSON_THROW_ON_ERROR);

		return $this->document->statistics(document: (array)$document);
	}//end statisticsFor()

	/**
	 * The template's data, found by slug inside the report-templates register.
	 *
	 * @return array<string, mixed>
	 */
	private function template(): array {
		$pair = $this->pairs->resolvePair(registerRef: self::TEMPLATES, schemaRef: self::TEMPLATES);
		$object = $this->objects->find(
			self::TEMPLATE,
			$pair['register'],
			$pair['schema'],
			false,
			false,
			false
		);

		return $object->getObject();
	}//end template()

	/**
	 * The schema's thresholds as template parameter values; empty when the schema sets none.
	 *
	 * @param string $register The register reference.
	 * @param string $schema   The schema reference.
	 *
	 * @return array<string, float>
	 */
	private function thresholds(string $register, string $schema): array {
		$configuration = ($this->pairs->resolvePair(registerRef: $register, schemaRef: $schema)['schema']->getConfiguration() ?? []);
		$thresholds = ($configuration['x-openregister-quality']['thresholds'] ?? []);
		$values = [];
		foreach (['good' => 'goodThreshold', 'fair' => 'fairThreshold'] as $key => $parameter) {
			if (is_array($thresholds) === true && is_numeric($thresholds[$key] ?? null) === true) {
				$values[$parameter] = (float)$thresholds[$key];
			}
		}

		return $values;
	}//end thresholds()
}//end class

<?php

/**
 * Parity: the `quality-statistics` template on the report engine gives the same figures as
 * QualityStatisticsService::statisticsFor() on the same objects and thresholds.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportClassifier;
use OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference;
use OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowFields;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportValueSpan;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Quality\QualityScopeMappers;
use OCA\OpenRegister\Service\Quality\QualityScorer;
use OCA\OpenRegister\Service\Quality\QualityStatisticsDocument;
use OCA\OpenRegister\Service\Quality\QualityEnvelopeBackfill;
use OCA\OpenRegister\Service\Quality\QualityStatisticsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

final class QualityStatisticsTemplateParityTest extends TestCase {
	/**
	 * Scores on and around every bucket edge and threshold, and objects without a score.
	 *
	 * @var array<int, float|null>
	 */
	private const SCORES = [0.0, 0.05, 0.1, 0.2, 0.3, 0.35, 0.4, 0.49, 0.5, 0.6, 0.6, 0.7, 0.75, 0.8, 0.85, 0.9, 0.95, 1.0, null, null];

	/**
	 * Threshold annotations: none (the scorer's defaults), and two declared sets.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function annotations(): array {
		return [
			'defaults' => [[]],
			'declared' => [['thresholds' => ['good' => 0.9, 'fair' => 0.6]]],
			'low'      => [['thresholds' => ['good' => 0.3, 'fair' => 0.1]]],
		];
	}//end annotations()

	/**
	 * The body score of the one object saved before the quality envelope existed.
	 *
	 * @var float
	 */
	private const BODY_ONLY_SCORE = 0.65;

	/**
	 * The fixture's objects: the score in the quality envelope, as the on-save listener writes it,
	 * plus one object saved before the envelope existed, whose score is only in its body.
	 *
	 * @return array<int, ObjectEntity>
	 */
	private static function objects(): array {
		$objects = [];
		foreach (self::SCORES as $index => $score) {
			$object = new ObjectEntity();
			$object->setUuid(sprintf('00000000-0000-0000-0000-%012d', ($index + 1)));
			$object->setObject(['title' => 'Object '.$index]);
			$quality = [];
			if ($score !== null) {
				$quality = ['score' => $score];
			}

			$object->setQuality($quality);
			$objects[] = $object;
		}

		$bodyOnly = new ObjectEntity();
		$bodyOnly->setUuid('00000000-0000-0000-0000-000000000999');
		$bodyOnly->setObject(['title' => 'Saved before the envelope', 'qualityScore' => self::BODY_ONLY_SCORE]);
		$bodyOnly->setQuality([]);
		$objects[] = $bodyOnly;

		return $objects;
	}//end objects()

	/**
	 * The figures of the old code.
	 *
	 * @param array<string, mixed> $annotation The schema's quality annotation.
	 *
	 * @return array<string, mixed>
	 */
	private function oldFigures(array $annotation): array {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-quality' => $annotation]);
		$register = new Register();
		$register->setId(1);
		$register->setSlug('reg');
		$register->setSchemas([1]);

		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('find')->willReturn($register);
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('findInIds')->willReturn($schema);
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn(self::objects());

		$service = new QualityStatisticsService(
			$objectService,
			new QualityScopeMappers($schemaMapper, $registerMapper),
			new QualityScorer(),
			$this->createMock(LoggerInterface::class)
		);

		return $service->statisticsFor('reg', 'sch');
	}//end oldFigures()

	/**
	 * The fixture's objects as the report engine's row reader gives them, after the envelope
	 * backfill ran: the engine reads only the envelope, so an object with only a body score
	 * is counted once the backfill copied that score into its envelope.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows(): array {
		$backfill = new QualityEnvelopeBackfill();
		$row = static function (ObjectEntity $object) use ($backfill): array {
			$backfill->fill(object: $object, quality: [], now: new DateTimeImmutable('2026-12-30'));
			return $object->getObject() + ['@self' => ['quality' => $object->getQuality()]];
		};
		return array_map($row, self::objects());
	}//end rows()

	/**
	 * The object with only a body score is counted by the old code and, once the backfill
	 * filled its envelope, by the template: 18 envelope scores plus the body-only one.
	 *
	 * @return void
	 */
	public function testTheBodyOnlyObjectIsCountedByBothAfterTheBackfill(): void {
		$old = $this->oldFigures(annotation: []);
		$new = $this->templateFigures(annotation: []);

		self::assertSame(19, $old['total']);
		self::assertSame($old['total'], array_sum($new['histogram']));
		// Bucket [0.6, 0.7): the two envelope scores of 0.6 and the body-only 0.65.
		self::assertSame(3, $new['histogram'][6]);
	}//end testTheBodyOnlyObjectIsCountedByBothAfterTheBackfill()

	/**
	 * The template's figures on the engine, with the thresholds the stats route reads from the annotation.
	 *
	 * @param array<string, mixed> $annotation The schema's quality annotation.
	 *
	 * @return array{average: float|null, buckets: array<string, int>, histogram: array<int, int>, document: array<string, mixed>}
	 */
	private function templateFigures(array $annotation): array {
		$register = json_decode((string)file_get_contents(__DIR__.'/../../../../lib/Settings/report_templates_register.json'), true);
		$isQuality = static fn (array $object): bool => ($object['slug'] ?? null) === 'quality-statistics';
		$template = array_values(array_filter($register['components']['objects'], $isQuality))[0];

		$values = ['register' => 'reg', 'schema' => 'sch'];
		foreach (['good' => 'goodThreshold', 'fair' => 'fairThreshold'] as $status => $parameter) {
			if (isset($annotation['thresholds'][$status]) === true) {
				$values[$parameter] = (float)$annotation['thresholds'][$status];
			}
		}

		$bound = (new ReportParameters())->bind(template: $template, values: $values);
		$sections = array_column($bound['sections'], null, 'key');
		$query = $this->sectionQuery();
		$source = new ReportSectionSource($bound, []);
		$period = new ReportPeriod('2026-01-01', '2026-12-31');

		$classifier = new ReportClassifier(section: $sections['buckets']);
		$buckets = ['good' => 0, 'fair' => 0, 'poor' => 0];
		foreach (self::rows() as $row) {
			$label = $classifier->labelOf(row: $row, today: new DateTimeImmutable('2026-12-29'));
			if (isset($buckets[$label]) === true) {
				$buckets[$label]++;
			}
		}

		$histogram = $query->data($source, $sections['histogram'], $period)['groups'];
		$bucketGroups = [];
		foreach ($buckets as $label => $count) {
			$bucketGroups[] = ['key' => $label, 'value' => $count];
		}

		$bucketGroups[] = ['key' => 'unscored', 'value' => 2];

		return [
			'average' => $query->data($source, $sections['average'], $period)['groups'][0]['value'],
			'buckets' => $buckets,
			'histogram' => array_column($histogram, 'value'),
			'document' => [
				'sections' => [
					['key' => 'average', 'type' => 'metric', 'groups' => $query->data($source, $sections['average'], $period)['groups']],
					['key' => 'buckets', 'type' => 'classify', 'groups' => $bucketGroups],
					['key' => 'histogram', 'type' => 'histogram', 'groups' => $histogram],
				],
			],
		];
	}//end templateFigures()

	/**
	 * A section query whose row reader reads the fixture's rows, and whose runner is never asked.
	 *
	 * @return ReportSectionQuery
	 */
	private function sectionQuery(): ReportSectionQuery {
		$dates = $this->getMockBuilder(ReportDateDifference::class)->disableOriginalConstructor()->onlyMethods(['values'])->getMock();
		$dates->method('values')->willReturnCallback(static function (ReportValueSpan $span): array {
			$values = [];
			foreach (self::rows() as $row) {
				$value = ReportRowFields::valueOf(row: $row, field: (string)$span->field());
				if (is_numeric($value) === true) {
					$values[] = (float)$value;
				}
			}

			return $values;
		});
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method($this->anything());

		return new ReportSectionQuery(
			new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)),
			new ReportObjectMetrics($dates, $this->createMock(ReportFieldProduct::class))
		);
	}//end sectionQuery()

	/**
	 * @param array<string, mixed> $annotation The schema's quality annotation.
	 *
	 * @return void
	 */
	#[DataProvider('annotations')]
	public function testTemplateGivesTheSameFiguresAsTheOldCode(array $annotation): void {
		$old = $this->oldFigures(annotation: $annotation);
		$new = $this->templateFigures(annotation: $annotation);

		self::assertSame($old['average'], $new['average']);
		self::assertSame($old['buckets'], $new['buckets']);
		self::assertSame(array_column($old['histogram'], 'count'), $new['histogram']);
		self::assertSame($old['total'], array_sum($new['histogram']));
	}//end testTemplateGivesTheSameFiguresAsTheOldCode()

	/**
	 * The stats route's response read from the engine's document equals the old response.
	 *
	 * @param array<string, mixed> $annotation The schema's quality annotation.
	 *
	 * @return void
	 */
	#[DataProvider('annotations')]
	public function testTheRouteShapeReadFromTheDocumentEqualsTheOldResponse(array $annotation): void {
		$old = $this->oldFigures(annotation: $annotation);
		$new = (new QualityStatisticsDocument())->statistics(document: $this->templateFigures(annotation: $annotation)['document']);

		self::assertSame($old, $new);
	}//end testTheRouteShapeReadFromTheDocumentEqualsTheOldResponse()
}//end class

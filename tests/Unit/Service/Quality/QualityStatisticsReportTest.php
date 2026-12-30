<?php

/**
 * Unit tests for QualityStatisticsReport.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\OpenRegister\Service\Quality\QualityScopeMappers;
use OCA\OpenRegister\Service\Quality\QualityStatisticsReport;
use PHPUnit\Framework\TestCase;

/**
 * The stats route renders the shipped `quality-statistics` template with the schema's thresholds.
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */
final class QualityStatisticsReportTest extends TestCase {
	/**
	 * The template as it ships in the register file.
	 *
	 * @return array<string, mixed>
	 */
	private static function shippedTemplate(): array {
		$file = json_decode((string)file_get_contents(__DIR__.'/../../../../lib/Settings/report_templates_register.json'), true);
		foreach ($file['components']['objects'] as $object) {
			if (($object['slug'] ?? null) === 'quality-statistics') {
				return $object;
			}
		}

		self::fail(message: 'report_templates_register.json ships no quality-statistics template');
	}//end shippedTemplate()

	/**
	 * A report over a schema with the given quality annotation; the generator records what it was asked.
	 *
	 * @param array<string, mixed>     $configuration The schema's configuration.
	 * @param array<string, mixed>     $calls         Filled with the generator's arguments and the finder's.
	 *
	 * @return QualityStatisticsReport
	 */
	private function report(array $configuration, array &$calls): QualityStatisticsReport {
		$register = new Register();
		$register->setId(1);
		$register->setSlug('reg');
		$register->setSchemas([1]);
		$schema = new Schema();
		$schema->setConfiguration($configuration);

		$registerMapper = $this->createMock(originalClassName: RegisterMapper::class);
		$registerMapper->method('find')->willReturnCallback(static function ($id) use ($register, &$calls) {
			$calls['registers'][] = $id;
			return $register;
		});
		$schemaMapper = $this->createMock(originalClassName: SchemaMapper::class);
		$schemaMapper->method('findInIds')->willReturn($schema);

		$template = new ObjectEntity();
		$template->setObject(self::shippedTemplate());
		$objects = $this->createMock(originalClassName: MagicObjectFinderInterface::class);
		$objects->method('find')->willReturnCallback(static function ($identifier, $reg, $sch) use ($template, $register, $schema, &$calls) {
			$calls['find'] = [$identifier, $reg === $register, $sch === $schema];
			return $template;
		});

		$document = ['sections' => [
			['key' => 'average', 'groups' => [['key' => 'value', 'value' => 0.65]]],
			['key' => 'buckets', 'groups' => [['key' => 'good', 'value' => 2], ['key' => 'fair', 'value' => 1], ['key' => 'poor', 'value' => 1], ['key' => 'unscored', 'value' => 3]]],
			['key' => 'histogram', 'groups' => array_map(static fn (int $i): array => ['key' => (string)$i, 'value' => ($i === 9 ? 2 : ($i === 5 ? 1 : ($i === 0 ? 1 : 0)))], range(0, 9))],
		]];
		$generator = $this->createMock(originalClassName: ReportTemplateGenerator::class);
		$generator->method('generate')->willReturnCallback(static function (array $tpl, ReportPeriod $period, string $format) use ($document, &$calls): array {
			$calls['generate'] = ['template' => $tpl, 'period' => $period, 'format' => $format];
			return ['mime' => 'application/json', 'filename' => 'q.json', 'bytes' => json_encode($document)];
		});

		return new QualityStatisticsReport(mappers: new QualityScopeMappers(schemaMapper: $schemaMapper, registerMapper: $registerMapper), objects: $objects, generator: $generator);
	}//end report()

	/**
	 * The template is the one inside the report-templates register, rendered as json over all time.
	 *
	 * @return void
	 */
	public function testRendersTheTemplateFromItsOwnRegisterAsJsonOverAllTime(): void {
		$calls = [];
		$this->report(configuration: [], calls: $calls)->statisticsFor('reg', 'sch', new DateTimeImmutable('2026-12-29'));

		$this->assertSame(expected: ['quality-statistics', true, true], actual: $calls['find']);
		$this->assertContains(needle: 'report-templates', haystack: $calls['registers']);
		$this->assertSame(expected: 'json', actual: $calls['generate']['format']);
		$this->assertSame(expected: '1970-01-01', actual: $calls['generate']['period']->from);
		$this->assertSame(expected: '2026-12-29', actual: $calls['generate']['period']->to);
		$this->assertSame(expected: 'reg', actual: $calls['generate']['template']['dataSource']['register']);
		$this->assertSame(expected: 'sch', actual: $calls['generate']['template']['dataSource']['schema']);
	}//end testRendersTheTemplateFromItsOwnRegisterAsJsonOverAllTime()

	/**
	 * The schema's own thresholds reach the classify section; without them the template's defaults hold.
	 *
	 * @return void
	 */
	public function testBindsTheSchemasThresholdsAndFallsBackToTheDefaults(): void {
		$calls = [];
		$this->report(configuration: ['x-openregister-quality' => ['thresholds' => ['good' => 0.9, 'fair' => 0.6]]], calls: $calls)
			->statisticsFor('reg', 'sch', new DateTimeImmutable('2026-12-29'));
		$values = $this->classifyValues(template: $calls['generate']['template']);
		$this->assertEqualsWithDelta(expected: 0.9, actual: $values['goodThreshold'], delta: 0.0001);
		$this->assertEqualsWithDelta(expected: 0.6, actual: $values['fairThreshold'], delta: 0.0001);

		$calls = [];
		$this->report(configuration: [], calls: $calls)->statisticsFor('reg', 'sch', new DateTimeImmutable('2026-12-29'));
		$values = $this->classifyValues(template: $calls['generate']['template']);
		$this->assertEqualsWithDelta(expected: 0.8, actual: $values['goodThreshold'], delta: 0.0001);
		$this->assertEqualsWithDelta(expected: 0.5, actual: $values['fairThreshold'], delta: 0.0001);
	}//end testBindsTheSchemasThresholdsAndFallsBackToTheDefaults()

	/**
	 * The engine's document comes back in the route's shape.
	 *
	 * @return void
	 */
	public function testAnswersInTheRoutesShape(): void {
		$calls = [];
		$stats = $this->report(configuration: [], calls: $calls)->statisticsFor('reg', 'sch', new DateTimeImmutable('2026-12-29'));

		$this->assertEqualsWithDelta(expected: 0.65, actual: $stats['average'], delta: 0.0001);
		$this->assertSame(expected: ['good' => 2, 'fair' => 1, 'poor' => 1], actual: $stats['buckets']);
		$this->assertSame(expected: 4, actual: $stats['total']);
		$this->assertCount(expectedCount: 10, haystack: $stats['histogram']);
		$this->assertSame(expected: ['min' => 0.9, 'max' => 1.0, 'count' => 2], actual: $stats['histogram'][9]);
	}//end testAnswersInTheRoutesShape()

	/**
	 * The bound values of the template's classify section.
	 *
	 * @param array<string, mixed> $template The bound template.
	 *
	 * @return array<string, mixed>
	 */
	private function classifyValues(array $template): array {
		foreach ($template['sections'] as $section) {
			if (($section['type'] ?? null) === 'classify') {
				return $section[ReportParameters::SECTION_VALUES];
			}
		}

		$this->fail(message: 'The template has no classify section');
	}//end classifyValues()
}//end class

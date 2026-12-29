<?php

/**
 * An `entities` report section counts one kind of OpenRegister entity, refuses an unknown kind and
 * reads the entities through the mappers, which hand the reader only what they may read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SourceMapper;
use OCA\OpenRegister\Db\WebhookLogMapper;
use OCA\OpenRegister\Search\Service\Reporting\ReportEntityCounts;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportEntityCounts
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource
 */
class ReportEntityCountsTest extends TestCase {

	private function counts(): ReportEntityCounts {
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('findAll')->willReturn([1, 2, 3]);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findAll')->willReturn([1, 2, 3, 4, 5]);
		$sources = $this->createMock(SourceMapper::class);
		$sources->method('findList')->willReturn([1, 2]);
		$configurations = $this->createMock(ConfigurationMapper::class);
		$configurations->method('findAll')->willReturn([1]);
		$organisations = $this->createMock(OrganisationMapper::class);
		$organisations->method('findAll')->willReturn([1, 2, 3, 4]);
		$logs = $this->createMock(WebhookLogMapper::class);
		$logs->method('countAll')->willReturn(42);

		return new ReportEntityCounts($registers, $schemas, $sources, $configurations, $organisations, $logs);
	}

	private function sectionRun(string $entity, string $type = 'total'): ReportSectionRun {
		$section = ['type' => $type, 'entity' => $entity, 'title' => 'Count'];
		$source = new ReportSectionSource(template: ['dataSource' => ['type' => 'entities']], section: $section);

		return new ReportSectionRun($source, $section, new ReportPeriod('2026-01-01', '2026-03-31'));
	}

	public function testASectionCountsOneKindOfEntity(): void {
		$counts = $this->counts();

		self::assertSame([['key' => 'Count', 'value' => 5]], $counts->data($this->sectionRun('schema'))['groups']);
		self::assertSame(3, $counts->data($this->sectionRun('register'))['groups'][0]['value']);
	}

	public function testEveryKindTheOverviewNeedsIsCounted(): void {
		$expected = ['register' => 3, 'schema' => 5, 'source' => 2, 'configuration' => 1, 'organisation' => 4, 'webhookLog' => 42];
		$counts = $this->counts();
		$actual = [];
		foreach (ReportSectionSource::ENTITIES as $entity) {
			$actual[$entity] = $counts->data($this->sectionRun($entity))['groups'][0]['value'];
		}

		self::assertSame($expected, $actual);
	}

	public function testAnUnknownKindIsRefusedNamingTheAllowedKinds(): void {
		try {
			new ReportSectionSource(template: ['dataSource' => ['type' => 'entities']], section: ['entity' => 'widget']);
			self::fail('accepted an unknown kind');
		} catch (InvalidArgumentException $refused) {
			self::assertStringContainsString('register, schema, source, configuration, organisation, webhookLog', $refused->getMessage());
		}
	}

	public function testASectionWithoutAKindIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		new ReportSectionSource(template: ['dataSource' => ['type' => 'entities']], section: []);
	}

	public function testOnlyATotalCanCountEntities(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->counts()->data($this->sectionRun('schema', 'grouped'));
	}
}

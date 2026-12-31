<?php

/**
 * A template rendered as its JSON export package through the generator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-map-its-rows-to-an-export-package
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Reporting\ReportExportPackageRender;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateServices;
use PHPUnit\Framework\TestCase;

final class ReportExportPackageRenderTest extends TestCase {

	/** @var array<int, array{filter: array<string, mixed>, fields: array<int, string>}> */
	private array $reads = [];

	private const TEMPLATE = [
		'name'       => 'Publicaties december',
		'dataSource' => ['register' => 'publications', 'schema' => 'publication'],
		'dateField'  => 'publishedAt',
		'export'     => [
			'elements' => [
				'title'     => ['from' => 'title', 'required' => true],
				'meta.date' => ['from' => 'publishedAt', 'required' => true],
			],
		],
	];

	/**
	 * A generator whose row reader answers `$rows` and records what it was asked.
	 *
	 * @param array<int, array<string, mixed>> $rows The objects of the data source.
	 *
	 * @return ReportTemplateGenerator
	 */
	private function generator(array $rows): ReportTemplateGenerator {
		$reader = $this->getMockBuilder(ReportRowReader::class)->disableOriginalConstructor()->onlyMethods(['pair', 'rows'])->getMock();
		$reader->method('pair')->willReturn([new Register(), new Schema()]);
		$reader->method('rows')->willReturnCallback(function (Register $register, Schema $schema, array $filter, array $fields) use ($rows): \Generator {
			$this->reads[] = ['filter' => $filter, 'fields' => $fields];
			yield from $rows;
		});

		return new ReportTemplateGenerator(
			new ReportRowSections($this->getMockBuilder(ReportSectionQuery::class)->disableOriginalConstructor()->getMock()),
			$this->getMockBuilder(ReportRenderService::class)->disableOriginalConstructor()->getMock(),
			new ReportTemplateServices(package: new ReportExportPackageRender($reader))
		);
	}//end generator()

	public function testATemplateRendersAsItsJsonPackageOverThePeriod(): void {
		$rows = [
			['title' => 'Besluit A', 'publishedAt' => '2026-12-01'],
			['title' => 'Besluit B', 'publishedAt' => '2026-12-02'],
		];

		$rendered = $this->generator($rows)->generate(self::TEMPLATE, new ReportPeriod('2026-12-01', '2026-12-31'), 'package-json');

		$this->assertSame('application/json', $rendered['mime']);
		$this->assertSame('publicaties-december.json', $rendered['filename']);
		$this->assertSame(
			[['title' => 'Besluit A', 'meta' => ['date' => '2026-12-01']], ['title' => 'Besluit B', 'meta' => ['date' => '2026-12-02']]],
			json_decode($rendered['bytes'], true)
		);
		$this->assertSame(['title', 'publishedAt'], $this->reads[0]['fields'], 'only the mapped fields are read');
		$this->assertArrayHasKey('publishedAt', $this->reads[0]['filter'], 'the data source is narrowed to the period');
	}

	public function testARowWithoutARequiredFieldRefusesTheRender(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('row 1 lacks meta.date');
		$this->generator([['title' => 'Besluit A']])->generate(self::TEMPLATE, new ReportPeriod('2026-12-01', '2026-12-31'), 'package-json');
	}

	public function testAMalformedMappingIsRefusedBeforeAnythingIsRead(): void {
		$template = self::TEMPLATE;
		$template['export'] = ['elements' => []];
		try {
			$this->generator([])->generate($template, new ReportPeriod('2026-12-01', '2026-12-31'), 'package-json');
			$this->fail('an empty mapping rendered');
		} catch (InvalidArgumentException $refused) {
			$this->assertStringContainsString('MUST name its `elements`', $refused->getMessage());
		}

		$this->assertSame([], $this->reads);
	}

	public function testATemplateRendersAsItsXmlPackage(): void {
		$template = self::TEMPLATE;
		$template['export']['xml'] = ['root' => 'publications', 'row' => 'publication'];
		$rows = [
			['title' => 'Besluit A', 'publishedAt' => '2026-12-01'],
			['title' => 'Besluit B', 'publishedAt' => '2026-12-02'],
		];

		$rendered = $this->generator($rows)->generate($template, new ReportPeriod('2026-12-01', '2026-12-31'), 'package-xml');

		$this->assertSame('application/xml', $rendered['mime']);
		$this->assertSame('publicaties-december.xml', $rendered['filename']);
		$xml = simplexml_load_string($rendered['bytes']);
		$this->assertNotFalse($xml, 'the package is well-formed XML');
		$this->assertSame('publications', $xml->getName());
		$this->assertSame(['Besluit A', 'Besluit B'], array_map('strval', $xml->xpath('/publications/publication/title')));
		$this->assertSame(['title', 'publishedAt'], $this->reads[0]['fields'], 'only the mapped fields are read');
	}

	public function testAnXmlPackageWithoutItsRootIsRefusedBeforeAnythingIsRead(): void {
		try {
			$this->generator([['title' => 'A', 'publishedAt' => '2026-12-01']])
				->generate(self::TEMPLATE, new ReportPeriod('2026-12-01', '2026-12-31'), 'package-xml');
			$this->fail('an XML package without a root rendered');
		} catch (InvalidArgumentException $refused) {
			$this->assertStringContainsString('xml.root', $refused->getMessage());
		}

		$this->assertSame([], $this->reads);
	}

	public function testAnXmlRowWithoutARequiredFieldRefusesTheRender(): void {
		$template = self::TEMPLATE;
		$template['export']['xml'] = ['root' => 'publications', 'row' => 'publication'];
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('row 1 lacks meta.date');
		$this->generator([['title' => 'Besluit A']])->generate($template, new ReportPeriod('2026-12-01', '2026-12-31'), 'package-xml');
	}

	public function testWithoutAPackageRendererThePackageIsRefused(): void {
		$generator = new ReportTemplateGenerator(
			new ReportRowSections($this->getMockBuilder(ReportSectionQuery::class)->disableOriginalConstructor()->getMock()),
			$this->getMockBuilder(ReportRenderService::class)->disableOriginalConstructor()->getMock()
		);
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('not available here');
		$generator->generate(self::TEMPLATE, new ReportPeriod('2026-12-01', '2026-12-31'), 'package-json');
	}
}//end class

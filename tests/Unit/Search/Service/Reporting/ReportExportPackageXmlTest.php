<?php

/**
 * A report's rows written as an XML export package, and the required-field check.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-render-its-export-package-as-xml
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DOMDocument;
use DOMXPath;
use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportExportPackageXml;
use PHPUnit\Framework\TestCase;

final class ReportExportPackageXmlTest extends TestCase {

	private const MAPPING = [
		'xml'      => ['root' => 'publications', 'row' => 'publication'],
		'elements' => [
			'id'          => ['from' => '@self.uuid', 'attribute' => true],
			'title'       => ['from' => 'title', 'required' => true],
			'meta.date'   => ['from' => 'publishedAt', 'required' => true],
			'meta.office' => ['from' => 'office', 'attribute' => true],
			'meta.tag'    => ['from' => 'tags'],
		],
	];

	private function document(string $xml): DOMDocument {
		$document = new DOMDocument();
		$this->assertTrue($document->loadXML($xml), 'the package is well-formed XML');

		return $document;
	}

	public function testRowsMapToOneRowElementEachWithElementsAndAttributes(): void {
		$rows = [
			[
				'@self'       => ['uuid' => 'u-1'],
				'title'       => 'Besluit A & B <concept>',
				'publishedAt' => '2026-12-01',
				'office'      => 'Noord "Oost"',
				'tags'        => ['woo', 'raad'],
			],
			['@self' => ['uuid' => 'u-2'], 'title' => 'Besluit C', 'publishedAt' => '2026-12-02'],
		];

		$xml   = (new ReportExportPackageXml())->package($rows, self::MAPPING);
		$xpath = new DOMXPath($this->document($xml));

		$this->assertSame('publications', $xpath->query('/*')->item(0)->nodeName);
		$this->assertSame(2, $xpath->query('/publications/publication')->length);
		$this->assertSame('u-1', $xpath->evaluate('string(/publications/publication[1]/@id)'));
		$this->assertSame('Besluit A & B <concept>', $xpath->evaluate('string(/publications/publication[1]/title)'));
		$this->assertSame('2026-12-01', $xpath->evaluate('string(/publications/publication[1]/meta/date)'));
		$this->assertSame('Noord "Oost"', $xpath->evaluate('string(/publications/publication[1]/meta/@office)'));
		$this->assertSame(2, $xpath->query('/publications/publication[1]/meta/tag')->length, 'a list repeats its element');
		$this->assertSame('u-2', $xpath->evaluate('string(/publications/publication[2]/@id)'));
		$this->assertSame(0, $xpath->query('/publications/publication[2]/meta/@office')->length, 'an absent value is left out');
		$this->assertSame(1, $xpath->query('/publications/publication[2]/meta')->length, 'paths with one parent share its element');
		$this->assertStringContainsString('&amp; B &lt;concept&gt;', $xml, 'values are escaped');
	}

	public function testANamespaceIsTheDefaultNamespaceOfEveryElement(): void {
		$mapping = self::MAPPING;
		$mapping['xml']['namespace'] = 'https://example.org/feed';

		$xpath = new DOMXPath($this->document((new ReportExportPackageXml())->package([['title' => 'A', 'publishedAt' => '2026-12-01']], $mapping)));
		$xpath->registerNamespace('f', 'https://example.org/feed');

		$this->assertSame('A', $xpath->evaluate('string(/f:publications/f:publication/f:title)'));
		$this->assertSame('2026-12-01', $xpath->evaluate('string(/f:publications/f:publication/f:meta/f:date)'));
	}

	public function testCharactersXmlCannotCarryAreLeftOut(): void {
		$xml = (new ReportExportPackageXml())->package([['title' => "Besluit\x01\x0BA", 'publishedAt' => true]], self::MAPPING);

		$xpath = new DOMXPath($this->document($xml));
		$this->assertSame('BesluitA', $xpath->evaluate('string(//title)'));
		$this->assertSame('true', $xpath->evaluate('string(//meta/date)'));
	}

	public function testNoRowsGiveAnEmptyRootElement(): void {
		$xpath = new DOMXPath($this->document((new ReportExportPackageXml())->package([], self::MAPPING)));

		$this->assertSame(1, $xpath->query('/publications')->length);
		$this->assertSame(0, $xpath->query('/publications/*')->length);
	}

	public function testARowWithoutARequiredFieldRefusesThePackageAndNamesIt(): void {
		$rows = [
			['title' => 'Besluit A', 'publishedAt' => '2026-12-01'],
			['office' => 'Zuid'],
		];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The export package is incomplete: row 2 lacks title, meta.date');
		(new ReportExportPackageXml())->package($rows, self::MAPPING);
	}

	public function testAMappingWithoutAnXmlShapeIsRefused(): void {
		$refusals = [
			'xml.root'           => ['elements' => self::MAPPING['elements']],
			'xml.row'            => ['xml' => ['root' => 'publications'], 'elements' => self::MAPPING['elements']],
			'element "1st.date"' => ['xml' => ['root' => 'a', 'row' => 'b'], 'elements' => ['1st.date' => ['from' => 'x']]],
			'xml.namespace'      => ['xml' => ['root' => 'a', 'row' => 'b', 'namespace' => 5], 'elements' => ['c' => ['from' => 'x']]],
		];
		foreach ($refusals as $named => $mapping) {
			try {
				(new ReportExportPackageXml())->shape($mapping);
				$this->fail('mapping accepted: '.json_encode($mapping));
			} catch (InvalidArgumentException $refused) {
				$this->assertStringContainsString($named, $refused->getMessage());
			}
		}
	}
}//end class

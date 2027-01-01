<?php

/**
 * Unit test for OoxmlPackage.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\OoxmlPackage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\OoxmlPackage::class)]
class OoxmlPackageTest extends TestCase {

	private const REL_NS = 'http://schemas.openxmlformats.org/package/2006/relationships';

	private const OFFICE_DOCUMENT = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument';

	private const CORE_PROPERTIES = 'http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties';

	/**
	 * Zip files written by a test, removed in tearDown.
	 *
	 * @var string[]
	 */
	private array $files = [];

	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}
	}

	/**
	 * Builds an open zip holding the given parts.
	 *
	 * @param array<string, string> $parts Part path => content.
	 *
	 * @return ZipArchive
	 */
	private function zipWith(array $parts): ZipArchive {
		$file          = tempnam(sys_get_temp_dir(), 'ooxml');
		$this->files[] = $file;
		$zip           = new ZipArchive();
		$zip->open($file, ZipArchive::OVERWRITE);
		foreach ($parts as $path => $content) {
			$zip->addFromString($path, $content);
		}

		$zip->close();
		$zip->open($file);

		return $zip;
	}

	private function rels(string $relationships): string {
		return '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="' . self::REL_NS . '">' . $relationships . '</Relationships>';
	}

	public function testTheMainPartIsTheInternalOfficeDocumentRelationship(): void {
		$zip = $this->zipWith(
			parts: [
				'_rels/.rels' => $this->rels(
					relationships: '<Relationship Id="rId0" Type="' . self::OFFICE_DOCUMENT . '" Target="https://example.org/doc.xml" TargetMode="External"/>'
					. '<Relationship Id="rId1" Type="' . self::CORE_PROPERTIES . '" Target="docProps/core.xml"/>'
					. '<Relationship Id="rId2" Type="' . self::OFFICE_DOCUMENT . '" Target="word/document.xml"/>'
				),
			]
		);

		$this->assertSame(expected: 'word/document.xml', actual: (new OoxmlPackage(zip: $zip, maxPartBytes: 100000))->mainPartPath());
	}

	public function testWithoutRelationshipsThereIsNoMainPart(): void {
		$zip = $this->zipWith(parts: ['word/document.xml' => '<doc/>']);

		$package = new OoxmlPackage(zip: $zip, maxPartBytes: 100000);

		$this->assertNull(actual: $package->mainPartPath());
		$this->assertSame(expected: [], actual: $package->refusedParts());
	}

	public function testPartRelationshipsResolveAgainstThePartFolder(): void {
		$zip = $this->zipWith(
			parts: [
				'word/_rels/document.xml.rels' => $this->rels(
					relationships: '<Relationship Id="rId1" Type="image" Target="media/image%201.png"/>'
					. '<Relationship Id="rId2" Type="styles" Target="./../word/styles.xml"/>'
					. '<Relationship Id="rId3" Type="theme" Target="/xl/theme.xml"/>'
					. '<Relationship Id="rId4" Type="escape" Target="../../outside.xml"/>'
					. '<Relationship Id="rId5" Type="link" Target="https://example.org" TargetMode="External"/>'
				),
			]
		);

		$relationships = (new OoxmlPackage(zip: $zip, maxPartBytes: 100000))->relationships(partPath: 'word/document.xml');

		$this->assertSame(
			expected: [
				'rId1' => ['type' => 'image', 'target' => 'word/media/image 1.png', 'external' => false],
				'rId2' => ['type' => 'styles', 'target' => 'word/styles.xml', 'external' => false],
				'rId3' => ['type' => 'theme', 'target' => 'xl/theme.xml', 'external' => false],
				'rId4' => ['type' => 'escape', 'target' => '../../outside.xml', 'external' => true],
				'rId5' => ['type' => 'link', 'target' => 'https://example.org', 'external' => true],
			],
			actual: $relationships
		);
	}

	public function testATopLevelPartReadsTheRootRelationshipsFolder(): void {
		$zip = $this->zipWith(
			parts: ['_rels/content.xml.rels' => $this->rels(relationships: '<Relationship Id="r" Type="t" Target="other.xml"/>')]
		);

		$this->assertSame(
			expected: ['r' => ['type' => 't', 'target' => 'other.xml', 'external' => false]],
			actual: (new OoxmlPackage(zip: $zip, maxPartBytes: 100000))->relationships(partPath: 'content.xml')
		);
	}

	public function testPartNamesAreMatchedWithoutCase(): void {
		$zip = $this->zipWith(parts: ['Word/Document.XML' => '<w:document xmlns:w="urn:w"/>']);

		$document = (new OoxmlPackage(zip: $zip, maxPartBytes: 100000))->readXml(path: 'word/document.xml');

		$this->assertSame(expected: 'document', actual: $document?->documentElement?->localName);
	}

	public function testAMissingOrEmptyPartIsNullButNotRefused(): void {
		$package = new OoxmlPackage(zip: $this->zipWith(parts: ['empty.xml' => '']), maxPartBytes: 100000);

		$this->assertNull(actual: $package->readXml(path: 'missing.xml'));
		$this->assertNull(actual: $package->readXml(path: 'empty.xml'));
		$this->assertSame(expected: [], actual: $package->refusedParts());
	}

	public function testOversizedDoctypeAndBrokenPartsAreRefused(): void {
		$package = new OoxmlPackage(
			zip: $this->zipWith(
				parts: [
					'big.xml'     => '<a>' . str_repeat('x', 200) . '</a>',
					'doctype.xml' => '<?xml version="1.0"?><!DOCTYPE a [<!ENTITY e "x">]><a>&e;</a>',
					'broken.xml'  => '<a><b></a>',
					'fine.xml'    => '<a>ok</a>',
				]
			),
			maxPartBytes: 100
		);

		$this->assertNull(actual: $package->readXml(path: 'big.xml'));
		$this->assertNull(actual: $package->readXml(path: 'doctype.xml'));
		$this->assertNull(actual: $package->readXml(path: 'broken.xml'));
		$this->assertSame(expected: 'ok', actual: $package->readXml(path: 'fine.xml')?->documentElement?->textContent);
		$this->assertSame(expected: ['big.xml', 'doctype.xml', 'broken.xml'], actual: $package->refusedParts());
	}
}//end class

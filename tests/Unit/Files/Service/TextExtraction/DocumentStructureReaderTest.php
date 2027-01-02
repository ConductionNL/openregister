<?php

/**
 * Reading a Word package's structure: the main part found through the package relationships or the default path, its styles found through its own relationships, the core-properties title when the body has none, and the parts refused for their size.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\DocumentStructureReader;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * @spec openspec/specs/text-extraction-word/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\OoxmlPackageFile::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\OoxmlPackage::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\DocumentBodyParser::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\DocumentPart::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\DocumentStyleMap::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\RelatedPartLookup::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\DocumentStructureReader::class)]
final class DocumentStructureReaderTest extends TestCase {

	private const W = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';

	private const RELS = 'xmlns="http://schemas.openxmlformats.org/package/2006/relationships"';

	private const TYPE = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';

	/**
	 * A file whose content is a zip of the given parts.
	 *
	 * @param array<string, string> $parts The parts by path.
	 *
	 * @return File
	 */
	private function package(array $parts): File {
		$path = tempnam(sys_get_temp_dir(), 'docx');
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		foreach ($parts as $name => $content) {
			$zip->addFromString($name, $content);
		}

		$zip->close();
		$bytes = (string)file_get_contents($path);
		unlink($path);

		$file = $this->createMock(File::class);
		$file->method('getContent')->willReturn($bytes);

		return $file;
	}//end package()

	/**
	 * A relationships part.
	 *
	 * @param array<string, string> $targets Target by relationship type suffix.
	 *
	 * @return string
	 */
	private static function rels(array $targets): string {
		$xml = '<?xml version="1.0"?><Relationships ' . self::RELS . '>';
		$id = 1;
		foreach ($targets as $type => $target) {
			$xml .= '<Relationship Id="rId' . ($id++) . '" Type="' . self::TYPE . $type . '" Target="' . $target . '"/>';
		}

		return $xml . '</Relationships>';
	}//end rels()

	/**
	 * A document body of paragraphs, each [style id, text].
	 *
	 * @param array<int, array{0: string, 1: string}> $paragraphs The paragraphs.
	 *
	 * @return string
	 */
	private static function document(array $paragraphs): string {
		$body = '';
		foreach ($paragraphs as [$style, $text]) {
			$properties = '';
			if ($style !== '') {
				$properties = '<w:pPr><w:pStyle w:val="' . $style . '"/></w:pPr>';
			}

			$body .= '<w:p>' . $properties . '<w:r><w:t>' . $text . '</w:t></w:r></w:p>';
		}

		return '<?xml version="1.0"?><w:document ' . self::W . '><w:body>' . $body . '</w:body></w:document>';
	}//end document()

	/**
	 * A styles part defining `Kop` as the given heading style name.
	 *
	 * @param string $name The style name.
	 *
	 * @return string
	 */
	private static function styles(string $name): string {
		return '<?xml version="1.0"?><w:styles ' . self::W . '><w:style w:type="paragraph" w:styleId="Kop"><w:name w:val="' . $name . '"/></w:style></w:styles>';
	}//end styles()

	/**
	 * A core-properties part with this title.
	 *
	 * @param string $title The title.
	 *
	 * @return string
	 */
	private static function core(string $title): string {
		return '<?xml version="1.0"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
			. ' xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>' . $title . '</dc:title></cp:coreProperties>';
	}//end core()

	/**
	 * Read a package with a generous part limit.
	 *
	 * @param array<string, string> $parts The parts by path.
	 * @param int $limit The largest part read, in bytes.
	 *
	 * @return array{structure: array|null, refused: array}
	 */
	private function read(array $parts, int $limit = 100000): array {
		return (new DocumentStructureReader(maxPartBytes: $limit))->read(file: $this->package($parts));
	}//end read()

	/**
	 * The main part and its styles are found through the relationships, and the core title fills in an empty body title.
	 *
	 * @return void
	 */
	public function testPartsFoundThroughRelationships(): void {
		$result = $this->read([
			'_rels/.rels' => self::rels(['officeDocument' => 'word/main.xml', 'metadata/core-properties' => 'meta/props.xml']),
			'word/main.xml' => self::document([['Kop', 'Intro'], ['', 'Body text']]),
			'word/_rels/main.xml.rels' => self::rels(['styles' => 'my-styles.xml']),
			'word/my-styles.xml' => self::styles(name: 'heading 2'),
			'word/styles.xml' => self::styles(name: 'heading 4'),
			'meta/props.xml' => self::core(title: ' Core title '),
			'docProps/core.xml' => self::core(title: 'Default core'),
		]);

		$this->assertSame(
			[
				'structure' => [
					'title' => 'Core title',
					'sections' => [['heading' => 'Intro', 'level' => 2, 'blocks' => [['type' => 'paragraph', 'text' => 'Body text']]]],
					'truncated' => false,
				],
				'refused' => [],
			],
			$result
		);
	}//end testPartsFoundThroughRelationships()

	/**
	 * Without relationships the default parts are read, and a title in the body wins over the core title.
	 *
	 * @return void
	 */
	public function testDefaultPartsAndBodyTitle(): void {
		$result = $this->read([
			'word/document.xml' => self::document([['Title', 'Body title'], ['Kop', 'Chapter']]),
			'word/styles.xml' => self::styles(name: 'heading 3'),
			'docProps/core.xml' => self::core(title: 'Core title'),
		]);

		$this->assertSame('Body title', $result['structure']['title']);
		$this->assertSame([['Chapter', 3]], array_map(fn (array $section): array => [$section['heading'], $section['level']], $result['structure']['sections']));
	}//end testDefaultPartsAndBodyTitle()

	/**
	 * An external styles relationship is not followed; the default styles part is read instead.
	 *
	 * @return void
	 */
	public function testExternalStylesRelationshipIsNotFollowed(): void {
		$result = $this->read([
			'word/document.xml' => self::document([['Kop', 'Chapter']]),
			'word/_rels/document.xml.rels' => '<?xml version="1.0"?><Relationships ' . self::RELS . '><Relationship Id="rId1" Type="' . self::TYPE . 'styles" Target="https://example.org/styles.xml" TargetMode="External"/></Relationships>',
			'word/styles.xml' => self::styles(name: 'heading 5'),
		]);

		$this->assertSame(5, $result['structure']['sections'][0]['level']);
		$this->assertSame('', $result['structure']['title']);
	}//end testExternalStylesRelationshipIsNotFollowed()

	/**
	 * A package without a document part has no structure.
	 *
	 * @return void
	 */
	public function testNoDocumentPartHasNoStructure(): void {
		$this->assertSame(['structure' => null, 'refused' => []], $this->read(['docProps/core.xml' => self::core(title: 'Only metadata')]));
	}//end testNoDocumentPartHasNoStructure()

	/**
	 * A document part over the size limit is refused and listed.
	 *
	 * @return void
	 */
	public function testOversizedDocumentIsRefused(): void {
		$result = $this->read(['word/document.xml' => self::document([['', str_repeat('x', 500)]])], limit: 100);

		$this->assertNull($result['structure']);
		$this->assertSame(['word/document.xml'], $result['refused']);
	}//end testOversizedDocumentIsRefused()
}//end class

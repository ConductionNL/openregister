<?php

/**
 * DocxSanitizer on packages the rich fixture leaves out: an empty
 * [Content_Types].xml, an empty header part and a data-bound content
 * control without content.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer;

use OCA\OpenRegister\Files\Service\File\Sanitizer\DocxSanitizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\DocxSanitizer::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\SanitizationReport::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\SanitizationRevisionCounts::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\SanitizationStructureCounts::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\DocxSanitizationRun::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OfficePartSurgery::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\RelsPrune::class)]
final class DocxSanitizerEdgesTest extends TestCase {

	private const W_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

	private const CONTENT_TYPES = '<?xml version="1.0" encoding="UTF-8"?>'
		. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
		. '<Default Extension="xml" ContentType="application/xml"/>'
		. '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
		. '<Override PartName="/word/comments.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.comments+xml"/>'
		. '</Types>';

	/**
	 * Temp files to remove after each test.
	 *
	 * @var list<string>
	 */
	private array $tempFiles = [];

	/**
	 * Remove temp files after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->tempFiles as $path) {
			if (file_exists($path) === true) {
				unlink($path);
			}
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * Write a package with the given parts and return its path.
	 *
	 * @param array<string, string> $parts Part name => content.
	 *
	 * @return string
	 */
	private function package(array $parts): string {
		$path = (string) tempnam(sys_get_temp_dir(), 'docx-edge-');
		$this->tempFiles[] = $path;
		$zip = new ZipArchive();
		$zip->open($path, (ZipArchive::CREATE | ZipArchive::OVERWRITE));
		foreach ($parts as $name => $content) {
			$zip->addFromString($name, $content);
		}

		$zip->close();

		return $path;
	}//end package()

	/**
	 * A document body wrapping the given inner XML.
	 *
	 * @param string $inner The body content.
	 *
	 * @return string
	 */
	private static function document(string $inner): string {
		return '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="' . self::W_NS . '"><w:body>' . $inner . '</w:body></w:document>';
	}//end document()

	/**
	 * Read one part of a package.
	 *
	 * @param string $path The package.
	 * @param string $part The part name.
	 *
	 * @return string|false
	 */
	private static function part(string $path, string $part): string|false {
		$zip = new ZipArchive();
		$zip->open($path);
		$content = $zip->getFromName($part);
		$zip->close();

		return $content;
	}//end part()

	/**
	 * An empty [Content_Types].xml is left as it is, while the comments part is still removed.
	 *
	 * @return void
	 */
	public function testAnEmptyContentTypesPartIsLeftAlone(): void {
		$path = $this->package(
			[
				'[Content_Types].xml' => '',
				'word/document.xml' => self::document('<w:p><w:r><w:t>Hallo</w:t></w:r></w:p>'),
				'word/comments.xml' => '<w:comments xmlns:w="' . self::W_NS . '"><w:comment w:id="0"/></w:comments>',
			]
		);

		$report = (new DocxSanitizer())->sanitize($path, $path);

		$this->assertSame(1, $report->commentsRemoved);
		$this->assertSame('', self::part($path, '[Content_Types].xml'));
		$this->assertFalse(self::part($path, 'word/comments.xml'));
	}//end testAnEmptyContentTypesPartIsLeftAlone()

	/**
	 * An empty header part is skipped and stays empty.
	 *
	 * @return void
	 */
	public function testAnEmptyHeaderPartIsSkipped(): void {
		$path = $this->package(
			[
				'[Content_Types].xml' => self::CONTENT_TYPES,
				'word/document.xml' => self::document('<w:p><w:r><w:t>Body</w:t></w:r></w:p>'),
				'word/header1.xml' => '',
			]
		);

		$report = (new DocxSanitizer())->sanitize($path, $path);

		$this->assertSame(0, $report->fieldCodesStripped);
		$this->assertSame('', self::part($path, 'word/header1.xml'));
		$this->assertStringNotContainsString('/word/comments.xml', (string) self::part($path, '[Content_Types].xml'));
	}//end testAnEmptyHeaderPartIsSkipped()

	/**
	 * A data-bound content control without content is removed; a bound one with content is unwrapped.
	 *
	 * @return void
	 */
	public function testADataBoundControlWithoutContentIsRemoved(): void {
		$empty = '<w:sdt><w:sdtPr><w:dataBinding w:xpath="/a/b"/><w:tag w:val="gone"/></w:sdtPr></w:sdt>';
		$full  = '<w:sdt><w:sdtPr><w:dataBinding w:xpath="/a/c"/><w:tag w:val="kept"/></w:sdtPr>'
			. '<w:sdtContent><w:p><w:r><w:t>Inhoud</w:t></w:r></w:p></w:sdtContent></w:sdt>';
		$path = $this->package(
			[
				'[Content_Types].xml' => self::CONTENT_TYPES,
				'word/document.xml' => self::document($empty . $full),
			]
		);

		(new DocxSanitizer())->sanitize($path, $path);

		$document = (string) self::part($path, 'word/document.xml');
		$this->assertStringNotContainsString('w:sdt', $document);
		$this->assertStringNotContainsString('gone', $document);
		$this->assertStringContainsString('Inhoud', $document);
	}//end testADataBoundControlWithoutContentIsRemoved()
	/**
	 * A complex field without a matching end is judged on the instruction text of every
	 * run after its begin, and only its begin run is removed.
	 *
	 * @return void
	 */
	public function testAnUnterminatedComplexFieldLosesOnlyItsBeginRun(): void {
		$paragraph = '<w:p>'
			. '<w:r><w:fldChar w:fldCharType="begin"/></w:r>'
			. '<w:r><w:instrText> AUTHOR </w:instrText></w:r>'
			. '<w:r><w:fldChar w:fldCharType="separate"/></w:r>'
			. '<w:r><w:t>CACHED-AUTHOR</w:t></w:r>'
			. '</w:p>';
		$path = $this->package(
			[
				'[Content_Types].xml' => self::CONTENT_TYPES,
				'word/document.xml' => self::document($paragraph),
			]
		);

		$report = (new DocxSanitizer())->sanitize($path, $path);

		$document = (string) self::part($path, 'word/document.xml');
		$this->assertSame(1, $report->fieldCodesStripped);
		$this->assertStringNotContainsString('fldCharType="begin"', $document);
		$this->assertStringContainsString('fldCharType="separate"', $document);
		$this->assertStringContainsString('AUTHOR </w:instrText>', $document);
		$this->assertStringContainsString('CACHED-AUTHOR', $document);
	}//end testAnUnterminatedComplexFieldLosesOnlyItsBeginRun()

	/**
	 * A complex field outside the strip list stays, and a matching field after it on the
	 * same paragraph is still removed from begin to end.
	 *
	 * @return void
	 */
	public function testAKeptComplexFieldDoesNotHideTheNextOne(): void {
		$field = static fn (string $instr, string $cached): string => '<w:r><w:fldChar w:fldCharType="begin"/></w:r>'
			. '<w:r><w:instrText> ' . $instr . ' </w:instrText></w:r>'
			. '<w:r><w:fldChar w:fldCharType="separate"/></w:r>'
			. '<w:r><w:t>' . $cached . '</w:t></w:r>'
			. '<w:r><w:fldChar w:fldCharType="end"/></w:r>';
		$path = $this->package(
			[
				'[Content_Types].xml' => self::CONTENT_TYPES,
				'word/document.xml' => self::document('<w:p>' . $field('DATE', 'CACHED-DATE') . $field('LASTSAVEDBY', 'CACHED-SAVER') . '</w:p>'),
			]
		);

		$report = (new DocxSanitizer())->sanitize($path, $path);

		$document = (string) self::part($path, 'word/document.xml');
		$this->assertSame(1, $report->fieldCodesStripped);
		$this->assertStringContainsString('CACHED-DATE', $document);
		$this->assertStringNotContainsString('CACHED-SAVER', $document);
		$this->assertSame(3, substr_count($document, 'w:fldChar '));
	}//end testAKeptComplexFieldDoesNotHideTheNextOne()
}//end class

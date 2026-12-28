<?php

/**
 * PptxSanitizerCoverageTest
 *
 * Edge cases of {@see \OCA\OpenRegister\Files\Service\File\Sanitizer\PptxSanitizer}
 * the fixture presentation of PptxSanitizerTest does not reach: a package
 * without a presentation part, a slide entry whose part is missing, a
 * `show="false"` slide and a modern-comments part. Each package is built
 * in-test with ZipArchive and the sanitised package is read back.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer;

use OCA\OpenRegister\Files\Service\File\Sanitizer\PptxSanitizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * A presentation with gaps in it is sanitised without losing what it has.
 *
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\PptxSanitizer::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackage::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackageReader::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPartNames::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlCommonParts::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OfficePartSurgery::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\SanitizationHiddenCounts::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\SanitizationReport::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\SanitizationRevisionCounts::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\SanitizationStructureCounts::class)]
class PptxSanitizerCoverageTest extends TestCase {

	private const NS = 'xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';

	private const RELS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

	private const CONTENT_TYPES = '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>';

	/**
	 * Paths to delete after the test.
	 *
	 * @var list<string>
	 */
	private array $paths = [];

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->paths as $path) {
			@unlink($path);
		}
	}//end tearDown()

	public function testAPackageWithoutAPresentationIsWrittenWithNothingCounted(): void {
		[$out, $report] = $this->sanitise(parts: [
			'[Content_Types].xml' => self::CONTENT_TYPES,
			'ppt/theme/theme1.xml' => '<?xml version="1.0"?><theme/>',
		]);

		$this->assertSame('<?xml version="1.0"?><theme/>', $out['ppt/theme/theme1.xml']);
		$this->assertArrayNotHasKey('ppt/presentation.xml', $out);
		$this->assertSame(0, $report['hiddenSlidesRemoved']);
		$this->assertSame(0, $report['speakerNotesRemoved']);
		$this->assertSame(0, $report['commentsRemoved']);
	}

	public function testAMissingSlideIsKeptAndAFalseShowSlideIsRemoved(): void {
		$rel = static fn (string $id, string $type, string $target): string => '<Relationship Id="' . $id . '" Type="' . self::RELS . '/' . $type . '" Target="' . $target . '"/>';
		$rels = static fn (string ...$items): string => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . implode('', $items) . '</Relationships>';
		$slide = static fn (string $text, string $show = ''): string => '<?xml version="1.0"?><p:sld ' . self::NS . $show . '><p:cSld>' . $text . '</p:cSld></p:sld>';

		[$out, $report] = $this->sanitise(parts: [
			'[Content_Types].xml' => self::CONTENT_TYPES,
			'ppt/presentation.xml' => '<?xml version="1.0"?><p:presentation ' . self::NS . '><p:sldIdLst>'
				. '<p:sldId id="256" r:id="rId1"/><p:sldId id="257" r:id="rId2"/><p:sldId id="258" r:id="rId3"/><p:sldId id="259" r:id="rId9"/></p:sldIdLst></p:presentation>',
			'ppt/_rels/presentation.xml.rels' => $rels(
				$rel('rId1', 'slide', 'slides/slide1.xml'),
				$rel('rId2', 'slide', 'slides/missing.xml'),
				$rel('rId3', 'slide', 'slides/slide3.xml')
			),
			'ppt/slides/slide1.xml' => $slide('Zichtbaar'),
			'ppt/slides/_rels/slide1.xml.rels' => $rels($rel('rId1', 'comments', '../comments/modernComment1.xml')),
			'ppt/comments/modernComment1.xml' => '<?xml version="1.0"?><p188:cmLst xmlns:p188="http://schemas.microsoft.com/office/powerpoint/2018/8/main"><p188:cm id="1"/><p188:cm id="2"/></p188:cmLst>',
			'ppt/slides/slide3.xml' => $slide('Verborgen', ' show="false"'),
		]);

		$this->assertSame(1, $report['hiddenSlidesRemoved'], 'a show="false" slide stayed');
		$this->assertArrayNotHasKey('ppt/slides/slide3.xml', $out);
		$this->assertStringNotContainsString('Verborgen', implode("\n", $out));
		$this->assertStringContainsString('r:id="rId2"', $out['ppt/presentation.xml'], 'the entry of a missing slide was removed');
		$this->assertStringContainsString('r:id="rId9"', $out['ppt/presentation.xml'], 'an entry without a relationship was removed');
		$this->assertStringContainsString('Zichtbaar', $out['ppt/slides/slide1.xml']);
		$this->assertArrayNotHasKey('ppt/comments/modernComment1.xml', $out);
		$this->assertSame(2, $report['commentsRemoved'], 'modern comments were not counted');
	}

	/**
	 * Zip the parts, sanitise them, and read the output back.
	 *
	 * @param array<string, string> $parts The parts.
	 *
	 * @return array{0: array<string, string>, 1: array<string, mixed>} The output parts and the report.
	 */
	private function sanitise(array $parts): array {
		$source = tempnam(sys_get_temp_dir(), 'pptx_') . '.pptx';
		$dest = tempnam(sys_get_temp_dir(), 'pptx_out_') . '.pptx';
		array_push($this->paths, $source, $dest);

		$zip = new ZipArchive();
		$zip->open($source, (ZipArchive::CREATE | ZipArchive::OVERWRITE));
		foreach ($parts as $name => $bytes) {
			$zip->addFromString($name, $bytes);
		}

		$zip->close();

		$report = (new PptxSanitizer(sentinel: 'Geanonimiseerd'))->sanitize($source, $dest)->jsonSerialize();

		$out = [];
		$zip = new ZipArchive();
		$this->assertTrue($zip->open($dest), 'the output is not a zip package');
		for ($index = 0; $index < $zip->numFiles; $index++) {
			$out[(string) $zip->getNameIndex($index)] = (string) $zip->getFromIndex($index);
		}

		$zip->close();

		return [$out, $report];
	}//end sanitise()
}//end class

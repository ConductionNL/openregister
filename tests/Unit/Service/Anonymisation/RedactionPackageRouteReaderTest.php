<?php

/**
 * Unit tests for RedactionPackageRouteReader::regions: which parts of an office package land in which leak route.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Anonymisation\RedactionLeakRoute;
use OCA\OpenRegister\Service\Anonymisation\RedactionPackageRouteReader;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class RedactionPackageRouteReaderTest extends TestCase {

	/**
	 * A zip package with the given parts, as bytes.
	 *
	 * @param array<string, string> $parts Part name => content.
	 *
	 * @return string
	 */
	private function package(array $parts): string {
		$path = tempnam(sys_get_temp_dir(), 'or-pkg-test-');
		$zip  = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		foreach ($parts as $name => $content) {
			$zip->addFromString($name, $content);
		}

		$zip->close();
		$bytes = (string) file_get_contents($path);
		unlink($path);

		return $bytes;
	}

	public function testBytesThatAreNoPackageHaveNoRegions(): void {
		$this->assertNull((new RedactionPackageRouteReader())->regions('%PDF-1.7 not a zip'));
	}

	public function testEachPartLandsInTheRouteItsNameNames(): void {
		$regions = (new RedactionPackageRouteReader())->regions($this->package([
			'word/document.xml'        => '<w:p>Body JANSEN</w:p>',
			'docProps/core.xml'        => '<dc:creator>Author PIETERS</dc:creator>',
			'word/media/image1.png'    => 'camera SERIAL',
			'docProps/thumbnail.jpeg'  => 'thumb-bytes',
			'word/comments.xml'        => '<w:comment>Reviewer note</w:comment>',
			'word/embeddings/sheet.bin' => 'attached-bytes',
		]));

		$this->assertSame(RedactionLeakRoute::ALL, array_keys($regions));
		$this->assertStringContainsString('body jansen', $regions[RedactionLeakRoute::TEXT_UNDER_MARK]);
		$this->assertStringContainsString('author pieters', $regions[RedactionLeakRoute::EXIF]);
		$this->assertStringContainsString('camera serial', $regions[RedactionLeakRoute::EXIF]);
		$this->assertStringNotContainsString('body jansen', $regions[RedactionLeakRoute::EXIF]);
		$this->assertStringContainsString('thumb-bytes', $regions[RedactionLeakRoute::EMBEDDED_PREVIEW]);
		$this->assertStringContainsString('reviewer note', $regions[RedactionLeakRoute::ANNOTATIONS_AND_FIELDS]);
		$this->assertStringContainsString('attached-bytes', $regions[RedactionLeakRoute::EMBEDDED_ATTACHMENT]);
		$this->assertSame('', $regions[RedactionLeakRoute::INCREMENTAL_UPDATE]);
		$this->assertSame('', $regions[RedactionLeakRoute::XMP]);
	}

	public function testTrackedChangesXmpAndAnnotationsAreCutFromTheBody(): void {
		$body    = '<w:body><w:del w:id="1"><w:r>Old NAME</w:r></w:del>'
			.'<x:xmpmeta><rdf:li>Meta SECRET</rdf:li></x:xmpmeta>'
			.'<office:annotation><text:p>Margin &amp; remark</text:p></office:annotation><w:p>Kept</w:p></w:body>';
		$regions = (new RedactionPackageRouteReader())->regions($this->package(['word/document.xml' => $body]));

		$this->assertStringContainsString('<w:del w:id="1"><w:r>old name</w:r></w:del>', $regions[RedactionLeakRoute::INCREMENTAL_UPDATE]);
		$this->assertStringNotContainsString('kept', $regions[RedactionLeakRoute::INCREMENTAL_UPDATE]);
		$this->assertStringContainsString('meta secret', $regions[RedactionLeakRoute::XMP]);
		$this->assertStringContainsString('margin & remark', $regions[RedactionLeakRoute::ANNOTATIONS_AND_FIELDS], 'the tag-free text is added');
		$this->assertStringNotContainsString('kept', $regions[RedactionLeakRoute::ANNOTATIONS_AND_FIELDS]);
	}

	public function testANestedPackageIsReadInto(): void {
		$inner   = $this->package(['word/document.xml' => str_repeat('<w:p>Inner WITNESS statement</w:p>', 40)]);
		$this->assertStringNotContainsString('Inner WITNESS', $inner, 'the inner part is stored compressed');
		$regions = (new RedactionPackageRouteReader())->regions($this->package(['word/embeddings/inner.docx' => $inner]));

		$this->assertStringContainsString('inner witness', $regions[RedactionLeakRoute::EMBEDDED_ATTACHMENT]);
		$this->assertStringContainsString('inner witness', $regions[RedactionLeakRoute::TEXT_UNDER_MARK]);
	}

	public function testARevisionsFolderIsAnIncrementalUpdate(): void {
		$regions = (new RedactionPackageRouteReader())->regions($this->package([
			'content.xml'          => 'plain',
			'Versions/Revisions/v1.xml' => 'earlier DRAFT',
		]));

		$this->assertStringContainsString('earlier draft', $regions[RedactionLeakRoute::INCREMENTAL_UPDATE]);
		$this->assertSame("plain\nearlier draft\n", $regions[RedactionLeakRoute::TEXT_UNDER_MARK]);
	}
	public function testAPackageThatCannotBeStagedHasNoRegions(): void {
		$bytes = $this->package(['word/document.xml' => '<w:p>Body JANSEN</w:p>']);
		FunctionShadow::override('tempnam', static fn (array $args, callable $real): mixed => false);

		try {
			$this->assertNull((new RedactionPackageRouteReader())->regions($bytes));
		} finally {
			FunctionShadow::reset();
		}
	}
}

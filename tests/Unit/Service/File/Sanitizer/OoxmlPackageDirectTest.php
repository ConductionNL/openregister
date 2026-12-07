<?php

/**
 * OoxmlPackageDirectTest
 *
 * Direct tests for the part-level calls of
 * {@see \OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackage} that the
 * sanitiser suites only reach through a whole document: part storage, the
 * relationship edits and the tree removal that follows relationships.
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

namespace OCA\OpenRegister\Tests\Unit\Service\File\Sanitizer;

use DOMDocument;
use OCA\OpenRegister\Exception\SanitizationException;
use OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackage;
use OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackageReader;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Part storage, relationship edits and tree removal of the sanitiser's package.
 */
final class OoxmlPackageDirectTest extends TestCase {

	private const CT_NS = 'http://schemas.openxmlformats.org/package/2006/content-types';

	/**
	 * Temporary files to remove after each test.
	 *
	 * @var list<string>
	 */
	private array $files = [];

	/**
	 * Remove the temporary files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A part that is put can be read back, and an absent part reads as null.
	 *
	 * @return void
	 */
	public function testPutHasGet(): void {
		$package = $this->package(parts: []);

		$this->assertFalse($package->has(name: 'word/document.xml'));
		$this->assertNull($package->get(name: 'word/document.xml'));

		$package->put(name: 'word/document.xml', bytes: '<w/>');

		$this->assertTrue($package->has(name: 'word/document.xml'));
		$this->assertSame('<w/>', $package->get(name: 'word/document.xml'));
	}//end testPutHasGet()

	/**
	 * Names lists every part, or only those matching a pattern, re-indexed.
	 *
	 * @return void
	 */
	public function testNamesFiltersByPattern(): void {
		$package = $this->package(parts: ['word/document.xml' => '<w/>', 'word/media/a.png' => 'png', 'docProps/core.xml' => '<c/>']);

		$this->assertCount(4, $package->names());
		$this->assertSame(['word/document.xml', 'word/media/a.png'], $package->names(pattern: '#^word/#'));
		$this->assertSame([], $package->names(pattern: '#^ppt/#'));
	}//end testNamesFiltersByPattern()

	/**
	 * PutDom stores the serialised document, which dom() reads back.
	 *
	 * @return void
	 */
	public function testPutDomRoundTrips(): void {
		$package = $this->package(parts: []);
		$dom     = new DOMDocument();
		$dom->loadXML('<root><child a="1"/></root>');

		$package->putDom(name: 'custom.xml', dom: $dom);

		$this->assertStringContainsString('<child a="1"/>', (string) $package->get(name: 'custom.xml'));
		$this->assertSame('root', $package->dom(name: 'custom.xml')?->documentElement?->nodeName);
	}//end testPutDomRoundTrips()

	/**
	 * An empty part has no DOM; a malformed one is refused as a corrupt package.
	 *
	 * @return void
	 */
	public function testDomOfEmptyAndMalformedParts(): void {
		$package = $this->package(parts: ['empty.xml' => '  ', 'bad.xml' => '<open>']);

		$this->assertNull($package->dom(name: 'empty.xml'));
		$this->assertNull($package->dom(name: 'absent.xml'));

		try {
			@$package->dom(name: 'bad.xml');
			$this->fail('A malformed part must be refused.');
		} catch (SanitizationException $exception) {
			$this->assertSame(SanitizationException::REASON_CORRUPT_ZIP, $exception->getReason());
		}
	}//end testDomOfEmptyAndMalformedParts()

	/**
	 * RemoveRelationships drops only the named ids and keeps the others.
	 *
	 * @return void
	 */
	public function testRemoveRelationshipsDropsOnlyNamedIds(): void {
		$package = $this->package(parts: $this->documentWithImageAndHeader());

		$package->removeRelationships(part: 'word/document.xml', ids: ['rId1']);

		$ids = array_column($package->relationships(part: 'word/document.xml'), 'id');
		$this->assertSame(['rId2', 'rId3'], $ids);
	}//end testRemoveRelationshipsDropsOnlyNamedIds()

	/**
	 * With no ids, or no rels part, removeRelationships changes nothing.
	 *
	 * @return void
	 */
	public function testRemoveRelationshipsWithoutIdsOrRelsIsANoOp(): void {
		$parts   = $this->documentWithImageAndHeader();
		$package = $this->package(parts: $parts);

		$package->removeRelationships(part: 'word/document.xml', ids: []);
		$package->removeRelationships(part: 'word/styles.xml', ids: ['rId1']);

		$this->assertSame($parts['word/_rels/document.xml.rels'], $package->get(name: 'word/_rels/document.xml.rels'));
		$this->assertFalse($package->has(name: 'word/_rels/styles.xml.rels'));
	}//end testRemoveRelationshipsWithoutIdsOrRelsIsANoOp()

	/**
	 * IsReferenced answers whether any rels part still targets a part.
	 *
	 * @return void
	 */
	public function testIsReferenced(): void {
		$package = $this->package(parts: $this->documentWithImageAndHeader());

		$this->assertTrue($package->isReferenced(name: 'word/media/image1.png'));
		$this->assertTrue($package->isReferenced(name: 'word/header1.xml'));
		$this->assertTrue($package->isReferenced(name: 'word/document.xml'), 'the root rels part targets the main document');
		$this->assertFalse($package->isReferenced(name: 'word/media/orphan.png'));
	}//end testIsReferenced()

	/**
	 * RemoveTree removes a part, its rels, its content-type override and the
	 * targets nothing else references, but keeps a target another part shares.
	 *
	 * @return void
	 */
	public function testRemoveTreeFollowsUnsharedTargets(): void {
		$package = $this->package(parts: $this->documentWithImageAndHeader());

		$removed = $package->removeTree(name: 'word/header1.xml');

		$this->assertSame(['word/header1.xml', 'word/media/logo.png'], $removed);
		$this->assertFalse($package->has(name: 'word/header1.xml'));
		$this->assertFalse($package->has(name: 'word/_rels/header1.xml.rels'));
		$this->assertFalse($package->has(name: 'word/media/logo.png'));
		$this->assertTrue($package->has(name: 'word/media/image1.png'), 'shared with the main document');
		$this->assertStringNotContainsString('/word/header1.xml', (string) $package->get(name: '[Content_Types].xml'));
		$this->assertStringContainsString('/word/document.xml', (string) $package->get(name: '[Content_Types].xml'));
	}//end testRemoveTreeFollowsUnsharedTargets()

	/**
	 * RemoveTree of an absent part removes nothing.
	 *
	 * @return void
	 */
	public function testRemoveTreeOfAbsentPart(): void {
		$package = $this->package(parts: $this->documentWithImageAndHeader());
		$before  = $package->names();

		$this->assertSame([], $package->removeTree(name: 'word/absent.xml'));
		$this->assertSame($before, $package->names());
	}//end testRemoveTreeOfAbsentPart()

	/**
	 * A package without a content-types part reads as encrypted, and a file
	 * that is no zip as corrupt.
	 *
	 * @return void
	 */
	public function testReadRefusesNonPackages(): void {
		$zip = $this->tempFile();
		$archive = new ZipArchive();
		$archive->open($zip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
		$archive->addFromString('word/document.xml', '<w/>');
		$archive->close();

		$this->assertReadRefused(path: $zip, reason: SanitizationException::REASON_ENCRYPTED);

		$text = $this->tempFile();
		file_put_contents($text, 'not a zip');
		$this->assertReadRefused(path: $text, reason: SanitizationException::REASON_CORRUPT_ZIP);
	}//end testReadRefusesNonPackages()

	/**
	 * A main document with an image and a header; the header has its own
	 * logo and shares the image, and a hyperlink is external.
	 *
	 * @return array<string, string> Parts by name.
	 */
	private function documentWithImageAndHeader(): array {
		return [
			'_rels/.rels' => $this->rels(rels: [['rId1', 'word/document.xml', false]]),
			'word/document.xml' => '<w:document xmlns:w="w"/>',
			'word/_rels/document.xml.rels' => $this->rels(
				rels: [
					['rId1', 'media/image1.png', false],
					['rId2', 'header1.xml', false],
					['rId3', 'https://example.com/', true],
				]
			),
			'word/header1.xml' => '<w:hdr xmlns:w="w"/>',
			'word/_rels/header1.xml.rels' => $this->rels(
				rels: [
					['rId1', 'media/logo.png', false],
					['rId2', '../word/media/image1.png', false],
				]
			),
			'word/media/image1.png' => 'png',
			'word/media/logo.png' => 'png',
			'word/media/orphan.png' => 'png',
		];
	}//end documentWithImageAndHeader()

	/**
	 * A rels part.
	 *
	 * @param list<array{0: string, 1: string, 2: bool}> $rels Id, target, external.
	 *
	 * @return string The XML.
	 */
	private function rels(array $rels): string {
		$xml = '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="' . OoxmlPackage::NS_RELS . '">';
		foreach ($rels as [$id, $target, $external]) {
			$mode = '';
			if ($external === true) {
				$mode = ' TargetMode="External"';
			}

			$xml .= '<Relationship Id="' . $id . '" Type="t" Target="' . $target . '"' . $mode . '/>';
		}

		return $xml . '</Relationships>';
	}//end rels()

	/**
	 * A package read from a zip holding the given parts plus a content-types part.
	 *
	 * @param array<string, string> $parts Parts by name.
	 *
	 * @return OoxmlPackage The package.
	 */
	private function package(array $parts): OoxmlPackage {
		$types = '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="' . self::CT_NS . '">'
			. '<Override PartName="/word/document.xml" ContentType="d"/>'
			. '<Override PartName="/word/header1.xml" ContentType="h"/></Types>';

		$path    = $this->tempFile();
		$archive = new ZipArchive();
		$archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
		$archive->addFromString('[Content_Types].xml', $types);
		foreach ($parts as $name => $bytes) {
			$archive->addFromString($name, $bytes);
		}

		$archive->close();

		return (new OoxmlPackageReader())->read(path: $path);
	}//end package()

	/**
	 * Assert that reading a path is refused with a reason.
	 *
	 * @param string $path   The file.
	 * @param string $reason The expected reason.
	 *
	 * @return void
	 */
	private function assertReadRefused(string $path, string $reason): void {
		try {
			@(new OoxmlPackageReader())->read(path: $path);
			$this->fail('Reading must be refused.');
		} catch (SanitizationException $exception) {
			$this->assertSame($reason, $exception->getReason());
		}
	}//end assertReadRefused()

	/**
	 * A temporary file path, removed after the test.
	 *
	 * @return string The path.
	 */
	private function tempFile(): string {
		$path          = (string) tempnam(sys_get_temp_dir(), 'ooxml');
		$this->files[] = $path;
		return $path;
	}//end tempFile()
}//end class

<?php

/**
 * SipPackageRunTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Edepot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use DOMDocument;
use DOMXPath;
use OCA\OpenRegister\Service\Edepot\SipContents;
use OCA\OpenRegister\Service\Edepot\SipLayout;
use OCA\OpenRegister\Service\Edepot\SipMetsDocument;
use OCA\OpenRegister\Service\Edepot\SipPackageRun;
use OCA\OpenRegister\Service\Edepot\SipPart;
use OCA\OpenRegister\Service\Edepot\SipPremisDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * One SIP package being built: its part, the objects with their files, and the METS and PREMIS documents for them.
 */
#[CoversClass(SipPackageRun::class)]
#[UsesClass(SipContents::class)]
#[UsesClass(SipLayout::class)]
#[UsesClass(SipMetsDocument::class)]
#[UsesClass(SipPart::class)]
#[UsesClass(SipPremisDocument::class)]
class SipPackageRunTest extends TestCase {

	private static function object(string $uuid): object {
		return new class($uuid) {
			public function __construct(private string $uuid) {
			}

			public function getUuid(): string {
				return $this->uuid;
			}
		};
	}//end object()

	private static function file(string $name, bool $rendition=false): array {
		return [
			'name' => $name,
			'path' => '/data/'.$name,
			'size' => 12,
			'format' => 'application/pdf',
			'checksum' => hash('sha256', $name),
			'isRendition' => $rendition,
		];
	}//end file()

	private static function xpath(string $xml): DOMXPath {
		$dom = new DOMDocument();
		$dom->loadXML($xml);
		$xpath = new DOMXPath($dom);
		$xpath->registerNamespace('mets', 'http://www.loc.gov/METS/');
		$xpath->registerNamespace('xlink', 'http://www.w3.org/1999/xlink');
		$xpath->registerNamespace('premis', 'info:lc/xmlns/premis-v2');

		return $xpath;
	}//end xpath()

	private static function packageRun(array $objectsWithFiles): SipPackageRun {
		return new SipPackageRun(
			part: new SipPart(transferId: 'transfer-1', sequenceNumber: 1, totalPackages: 1, format: 'zip'),
			objectsWithFiles: $objectsWithFiles
		);
	}//end packageRun()

	public function testARunStartsWithEmptyContentsAndKeepsItsPartAndObjects(): void {
		$items = [['object' => self::object('obj-1'), 'files' => []]];
		$run   = self::packageRun(objectsWithFiles: $items);

		$this->assertSame('transfer-1', $run->part->transferId);
		$this->assertSame($items, $run->objectsWithFiles);
		$this->assertSame([], $run->contents->metadataFiles());
		$this->assertSame('sip-manifest.json', $run->contents->entries()[0]['path']);
	}//end testARunStartsWithEmptyContentsAndKeepsItsPartAndObjects()

	public function testTheMetsDocumentHasADivPerObjectAndAFilePerContentFile(): void {
		$run = self::packageRun(
			objectsWithFiles: [
				['object' => self::object('obj-1'), 'files' => [self::file(name: 'a.pdf'), self::file(name: 'a-r.pdf', rendition: true)]],
				['object' => self::object('obj-2'), 'files' => []],
			]
		);

		$xpath = self::xpath(xml: $run->metsXml());

		$this->assertSame('transfer-1', $xpath->evaluate('string(/mets:mets/@OBJID)'));
		$this->assertSame(2.0, $xpath->evaluate('count(//mets:div[@TYPE="object"])'));
		$this->assertSame('obj-1', $xpath->evaluate('string(//mets:div[@TYPE="object"][1]/@LABEL)'));
		$this->assertSame('obj-2', $xpath->evaluate('string(//mets:div[@TYPE="object"][2]/@LABEL)'));
		$this->assertSame(2.0, $xpath->evaluate('count(//mets:file)'));
		$hrefs = [];
		foreach ($xpath->query('//mets:FLocat/@xlink:href') as $href) {
			$hrefs[] = $href->nodeValue;
		}

		$this->assertContains('objects/obj-1/content/original/a.pdf', $hrefs);
		$this->assertContains('objects/obj-1/content/rendition/a-r.pdf', $hrefs);
	}//end testTheMetsDocumentHasADivPerObjectAndAFilePerContentFile()

	public function testMetadataListedInTheRunsContentsAppearsInTheMetsDocument(): void {
		$run = self::packageRun(objectsWithFiles: [['object' => self::object('obj-1'), 'files' => []]]);
		$row = $run->contents->addDocument(path: 'objects/obj-1/metadata/object.xml', content: '<object/>');
		$run->contents->listAsMetadata(uuid: 'obj-1', row: $row);

		$xpath = self::xpath(xml: $run->metsXml());

		$this->assertSame(1.0, $xpath->evaluate('count(//mets:file)'));
		$this->assertSame('objects/obj-1/metadata/object.xml', $xpath->evaluate('string(//mets:FLocat/@xlink:href)'));
	}//end testMetadataListedInTheRunsContentsAppearsInTheMetsDocument()

	public function testThePremisDocumentHasAnObjectPerFileAcrossObjects(): void {
		$run = self::packageRun(
			objectsWithFiles: [
				['object' => self::object('obj-1'), 'files' => [self::file(name: 'a.pdf')]],
				['object' => self::object('obj-2'), 'files' => [self::file(name: 'b.pdf'), self::file(name: 'c.pdf', rendition: true)]],
			]
		);

		$xpath = self::xpath(xml: $run->premisXml());

		$this->assertSame(3.0, $xpath->evaluate('count(//premis:object)'));
		$this->assertSame('transfer-1', $xpath->evaluate('string(//premis:eventIdentifierValue)'));
		$values = [];
		foreach ($xpath->query('//premis:objectIdentifierValue') as $value) {
			$values[] = $value->textContent;
		}

		$this->assertSame(
			['objects/obj-1/content/original/a.pdf', 'objects/obj-2/content/original/b.pdf', 'objects/obj-2/content/rendition/c.pdf'],
			$values
		);
	}//end testThePremisDocumentHasAnObjectPerFileAcrossObjects()

	public function testWithoutObjectsBothDocumentsAreEmptyButValid(): void {
		$run = self::packageRun(objectsWithFiles: []);

		$this->assertSame(0.0, self::xpath(xml: $run->metsXml())->evaluate('count(//mets:file)'));
		$this->assertSame(0.0, self::xpath(xml: $run->premisXml())->evaluate('count(//premis:object)'));
	}//end testWithoutObjectsBothDocumentsAreEmptyButValid()
}//end class

<?php

/**
 * A transfer request refuses what cannot be packaged and splits its objects into
 * batches; a package run writes its own METS and PREMIS documents.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Edepot
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Edepot\SipPackageRun;
use OCA\OpenRegister\Service\Edepot\SipPart;
use OCA\OpenRegister\Service\Edepot\TransferPackageRequest;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see TransferPackageRequest::assertBuildable()}, {@see TransferPackageRequest::batches()},
 * {@see SipPackageRun::metsXml()} and {@see SipPackageRun::premisXml()}.
 */
class TransferPackageRequestAndRunTest extends TestCase {

	private static function item(string $uuid, int ...$sizes): array {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$files = [];
		foreach ($sizes as $index => $size) {
			$files[] = ['name' => "f{$index}.pdf", 'size' => $size, 'format' => 'application/pdf', 'checksum' => "c{$index}", 'isRendition' => false];
		}

		return ['object' => $object, 'files' => $files];
	}

	public function testAnEmptyTransferIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('No objects provided for SIP package');
		(new TransferPackageRequest(transferId: 't', objectsWithFiles: []))->assertBuildable();
	}

	public function testAnUnknownFormatIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Unknown SIP output format 'tar' (expected 'zip' or 'bagit')");
		(new TransferPackageRequest(transferId: 't', objectsWithFiles: [self::item('a', 1)], format: 'tar'))->assertBuildable();
	}

	public function testZipAndBagitAreBuildable(): void {
		(new TransferPackageRequest(transferId: 't', objectsWithFiles: [self::item('a', 1)]))->assertBuildable();
		(new TransferPackageRequest(transferId: 't', objectsWithFiles: [self::item('a', 1)], format: 'bagit'))->assertBuildable();
		$this->addToAssertionCount(2);
	}

	public function testObjectsFillABatchUpToTheMaximumAndAnOversizedOneStandsAlone(): void {
		$request = new TransferPackageRequest(
			transferId: 't',
			objectsWithFiles: [self::item('a', 40, 20), self::item('b', 40), self::item('c', 150), self::item('d', 10)]
		);

		$uuids = array_map(
			static fn (array $batch): array => array_map(static fn (array $item): string => $item['object']->getUuid(), $batch),
			$request->batches(maxSize: 100)
		);

		$this->assertSame([['a', 'b'], ['c'], ['d']], $uuids);
	}

	public function testARunWritesOnePremisFilePerContentFileAndOneMetsDivPerObject(): void {
		$run = new SipPackageRun(
			part: new SipPart(transferId: 't9', sequenceNumber: 1, totalPackages: 1, format: 'zip'),
			objectsWithFiles: [self::item('a', 3, 4), self::item('b', 5)]
		);

		$premis = new \SimpleXMLElement($run->premisXml());
		$premis->registerXPathNamespace('premis', 'info:lc/xmlns/premis-v2');
		$this->assertSame(
			['objects/a/content/original/f0.pdf', 'objects/a/content/original/f1.pdf', 'objects/b/content/original/f0.pdf'],
			array_map('strval', $premis->xpath('//premis:objectIdentifierValue'))
		);
		$this->assertSame('t9', (string)$premis->xpath('//premis:eventIdentifierValue')[0]);

		$mets = new \SimpleXMLElement($run->metsXml());
		$mets->registerXPathNamespace('mets', 'http://www.loc.gov/METS/');
		$this->assertSame('t9', (string)$mets['OBJID']);
		$this->assertCount(1, $mets->xpath('//mets:div[@LABEL="a"]'));
		$this->assertCount(1, $mets->xpath('//mets:div[@LABEL="b"]'));
	}
}//end class

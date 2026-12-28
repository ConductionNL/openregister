<?php

/**
 * SipPackageFiller: fills the contents of one SIP package part.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Edepot\MdtoBestandGenerator;
use OCA\OpenRegister\Service\Edepot\MdtoXmlGenerator;
use OCA\OpenRegister\Service\Edepot\SipPackageFiller;
use OCA\OpenRegister\Service\Edepot\SipPackageRun;
use OCA\OpenRegister\Service\Edepot\SipPart;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Edepot\SipPackageFiller
 * @uses   \OCA\OpenRegister\Service\Edepot\SipPackageRun
 * @uses   \OCA\OpenRegister\Service\Edepot\SipPart
 * @uses   \OCA\OpenRegister\Service\Edepot\SipContents
 * @uses   \OCA\OpenRegister\Service\Edepot\SipLayout
 * @uses   \OCA\OpenRegister\Service\Edepot\SipMetsDocument
 * @uses   \OCA\OpenRegister\Service\Edepot\SipPremisDocument
 * @uses   \OCA\OpenRegister\Service\Edepot\MdtoBestandGenerator
 */
class SipPackageFillerTest extends TestCase {

	/**
	 * The paths of the entries a run holds, in order.
	 *
	 * @param SipPackageRun $run The run.
	 *
	 * @return array<int, string>
	 */
	private function paths(SipPackageRun $run): array {
		return array_column($run->contents->entries(), 'path');
	}//end paths()

	/**
	 * An object with a uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setObject(['title' => 'Dossier']);

		return $object;
	}//end object()

	/**
	 * A package without objects still carries its METS and PREMIS documents and manifest.
	 *
	 * @return void
	 */
	public function testAnEmptyPackageCarriesTheTwoDocuments(): void {
		$run = new SipPackageRun(new SipPart('t-1', 1, 1, 'zip'), []);

		(new SipPackageFiller($this->createMock(MdtoXmlGenerator::class)))->fill($run);

		$this->assertSame(['mets.xml', 'premis.xml', 'sip-manifest.json'], $this->paths($run));
	}//end testAnEmptyPackageCarriesTheTwoDocuments()

	/**
	 * A split transfer's package also carries the sequence file.
	 *
	 * @return void
	 */
	public function testASplitPackageCarriesTheSequenceFile(): void {
		$run = new SipPackageRun(new SipPart('t-1', 2, 3, 'zip'), []);

		(new SipPackageFiller($this->createMock(MdtoXmlGenerator::class)))->fill($run);

		$this->assertContains('sip-sequence.json', $this->paths($run));
		$sequence = array_values(array_filter($run->contents->entries(), static fn (array $e) => $e['path'] === 'sip-sequence.json'));
		$this->assertSame(2, json_decode($sequence[0]['content'], true)['sequenceNumber']);
	}//end testASplitPackageCarriesTheSequenceFile()

	/**
	 * An object adds its MDTO document and metadata snapshot, and a content file on disk adds the file and its sidecar.
	 *
	 * @return void
	 */
	public function testAnObjectAndItsContentFileAreAdded(): void {
		$path = tempnam(sys_get_temp_dir(), 'sipfill');
		file_put_contents($path, 'content');
		$file = [
			'path'        => $path,
			'name'        => 'a.txt',
			'size'        => 7,
			'checksum'    => hash('sha256', 'content'),
			'format'      => 'text/plain',
			'isRendition' => false,
		];
		$missing = ['path' => '/nonexistent/b.txt', 'name' => 'b.txt'] + $file;

		$generator = $this->createMock(MdtoXmlGenerator::class);
		$generator->method('generate')->willReturn('<mdto/>');
		$generator->method('generateBestand')->willReturn('<bestand/>');

		$run = new SipPackageRun(new SipPart('t-1', 1, 1, 'zip'), [['object' => $this->object(), 'files' => [$file, $missing]]]);
		(new SipPackageFiller($generator))->fill($run);
		unlink($path);

		$paths = $this->paths($run);
		$this->assertContains('objects/u-1/mdto.xml', $paths);
		$this->assertContains('objects/u-1/metadata.json', $paths);
		$this->assertContains('objects/u-1/content/original/a.txt', $paths);
		$this->assertNotContains('objects/u-1/content/original/b.txt', $paths);
		$this->assertContains('objects/u-1/content/original/a.txt'.MdtoBestandGenerator::SIDECAR_SUFFIX, $paths);
	}//end testAnObjectAndItsContentFileAreAdded()

	/**
	 * An object that misses a transfer precondition refuses the whole package.
	 *
	 * @return void
	 */
	public function testAnObjectMissingAPreconditionRefusesThePackage(): void {
		$generator = $this->createMock(MdtoXmlGenerator::class);
		$generator->method('assertTransferPreconditions')->willThrowException(new InvalidArgumentException('no retention period'));

		$run = new SipPackageRun(new SipPart('t-1', 1, 1, 'zip'), [['object' => $this->object(), 'files' => []]]);

		$this->expectException(InvalidArgumentException::class);
		(new SipPackageFiller($generator))->fill($run);
	}//end testAnObjectMissingAPreconditionRefusesThePackage()
}//end class

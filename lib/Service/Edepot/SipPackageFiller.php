<?php

/**
 * OpenRegister SIP Package Filler
 *
 * Fills one SIP package part: each object's MDTO record, metadata and content
 * files with their sidecars, then the METS and PREMIS documents and, for a split
 * transfer, the sequence file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Edepot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/edepot-transfer/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Edepot;

use InvalidArgumentException;

/**
 * Fills the contents of one SIP package part. Split out of SipPackageBuilder, which packs and writes the parts.
 *
 * @spec openspec/specs/edepot-transfer/spec.md
 */
final class SipPackageFiller {

	/**
	 * Constructor.
	 *
	 * @param MdtoXmlGenerator $mdtoGenerator Writes each object's MDTO record and each file's sidecar.
	 */
	public function __construct(
		private readonly MdtoXmlGenerator $mdtoGenerator,
	) {
	}//end __construct()

	/**
	 * Add the part's objects, the METS and PREMIS documents and, for a split transfer, the sequence file.
	 *
	 * @param SipPackageRun $run The part and its objects.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md
	 */
	public function fill(SipPackageRun $run): void {
		$contents = $run->contents;
		foreach ($run->objectsWithFiles as $item) {
			$this->addObject(contents: $contents, item: $item);
		}

		$contents->addDocument(path: 'mets.xml', content: self::metsXml(run: $run));
		$contents->addDocument(path: 'premis.xml', content: self::premisXml(run: $run));
		if ($run->part->isSplit() === true) {
			$contents->addDocument(path: 'sip-sequence.json', content: $run->part->sequenceJson());
		}
	}//end fill()

	/**
	 * Add one object: its MDTO document, its data snapshot and its content files.
	 *
	 * The retention period is required to TRANSFER, though MDTO allows the
	 * element to be absent. Asking here keeps the export endpoint able to
	 * serialise a record whose period is unknown.
	 *
	 * @param SipContents          $contents The package contents.
	 * @param array<string, mixed> $item     The object with its files.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the object misses a transfer precondition.
	 */
	private function addObject(SipContents $contents, array $item): void {
		$object    = $item['object'];
		$uuid      = $object->getUuid();
		$objectDir = "objects/{$uuid}";
		$this->mdtoGenerator->assertTransferPreconditions($object);

		$mdtoXml = $this->mdtoGenerator->generate($object, $item['files']);
		$contents->listAsMetadata(uuid: $uuid, row: $contents->addDocument(path: "{$objectDir}/mdto.xml", content: $mdtoXml));
		$metadataJson = json_encode($object->jsonSerialize(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
		$contents->addDocument(path: "{$objectDir}/metadata.json", content: $metadataJson);
		$this->addContentFiles(contents: $contents, item: $item);
	}//end addObject()

	/**
	 * Add the object's content files that are on disk, each with its MDTO bestand sidecar.
	 *
	 * @param SipContents          $contents The package contents.
	 * @param array<string, mixed> $item     The object with its files.
	 *
	 * @return void
	 */
	private function addContentFiles(SipContents $contents, array $item): void {
		$object = $item['object'];
		foreach ($item['files'] as $file) {
			if (file_exists($file['path']) === false) {
				continue;
			}

			$filePath = "objects/{$object->getUuid()}/content/".SipLayout::subDir(file: $file)."/{$file['name']}";
			$contents->addFile(path: $filePath, file: $file);
			$sidecar = $this->mdtoGenerator->generateBestand($object, $file);
			$row = $contents->addDocument(path: $filePath.MdtoBestandGenerator::SIDECAR_SUFFIX, content: $sidecar);
			$contents->listAsMetadata(uuid: $object->getUuid(), row: $row);
		}
	}//end addContentFiles()

	/**
	 * The package's mets.xml.
	 *
	 * @param SipPackageRun $run The package, with its contents for the MDTO documents.
	 *
	 * @return string The document.
	 */
	private static function metsXml(SipPackageRun $run): string {
		$mets = new SipMetsDocument(transferId: $run->part->transferId);
		foreach ($run->objectsWithFiles as $item) {
			$mets->addObject(item: $item, contents: $run->contents);
		}

		return $mets->xml();
	}//end metsXml()

	/**
	 * The package's premis.xml.
	 *
	 * @param SipPackageRun $run The package.
	 *
	 * @return string The document.
	 */
	private static function premisXml(SipPackageRun $run): string {
		$premis = new SipPremisDocument(transferId: $run->part->transferId);
		foreach ($run->objectsWithFiles as $item) {
			foreach ($item['files'] as $file) {
				$premis->addFile(uuid: $item['object']->getUuid(), file: $file);
			}
		}

		return $premis->xml();
	}//end premisXml()
}//end class

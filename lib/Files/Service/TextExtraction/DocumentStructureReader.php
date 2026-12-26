<?php

/**
 * OpenRegister Document Structure Reader
 *
 * Opens a Word document's OOXML package (bounded, through OoxmlPackageFile)
 * and reads its main document part, with the styles and numbering parts it
 * points at, into the structure DocumentExtractor returns: the title and the
 * sections under their headings. When the body carries no title, the core
 * properties title is used. Also hands back the names of the parts the package
 * refused, so the caller can log them (names only, never content). Split out
 * of DocumentExtractor so the extractor keeps the guard, logging and flat text.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction-document/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use DOMDocument;
use OCP\Files\File;

/**
 * Reads a Word package into its structure and the parts it refused.
 *
 * @psalm-import-type DocumentStructure from DocumentExtractor
 * @spec openspec/specs/text-extraction-document/spec.md#requirement-hostile-input-is-bounded-req-docx-009
 *
 * @psalm-type DocumentPackageRead = array{structure: DocumentStructure|null, refused: list<string>}
 */
class DocumentStructureReader {

	/**
	 * The section parser for the main document part.
	 *
	 * @var DocumentBodyParser
	 */
	private readonly DocumentBodyParser $bodyParser;

	/**
	 * Constructor.
	 *
	 * @param int $maxPartBytes The largest part the package reader accepts.
	 */
	public function __construct(
		private readonly int $maxPartBytes,
	) {
		$this->bodyParser = new DocumentBodyParser();
	}//end __construct()

	/**
	 * Open the file's package and read its structure and refused part names.
	 *
	 * Throws whatever opening or parsing the package throws; the package is closed either way.
	 *
	 * @param File $file The document.
	 *
	 * @return DocumentPackageRead
	 *
	 * @spec openspec/specs/text-extraction-document/spec.md#requirement-hostile-input-is-bounded-req-docx-009
	 */
	public function read(File $file): array {
		$packageFile = new OoxmlPackageFile(maxPartBytes: $this->maxPartBytes);
		try {
			$package = $packageFile->open(file: $file);
			$structure = $this->readDocument(package: $package);
			return ['structure' => $structure, 'refused' => $package->refusedParts()];
		} finally {
			$packageFile->close();
		}
	}//end read()

	/**
	 * Read the document part with its styles, numbering and title.
	 *
	 * @param OoxmlPackage $package The opened package.
	 *
	 * @return DocumentStructure|null Null when there is no readable document part.
	 *
	 * @spec openspec/specs/text-extraction-document/spec.md#requirement-content-comes-back-in-sections-under-their-heading-req-docx-001
	 * @spec openspec/specs/text-extraction-document/spec.md#requirement-hostile-input-is-bounded-req-docx-009
	 */
	private function readDocument(OoxmlPackage $package): ?array {
		$part = $this->documentPart(package: $package, mainPath: ($package->mainPartPath() ?? 'word/document.xml'));
		if ($part === null) {
			return null;
		}

		$structure = $this->bodyParser->parsePart(part: $part);
		if ($structure !== null && $structure['title'] === '') {
			$structure['title'] = $this->coreTitle(package: $package);
		}

		return $structure;
	}//end readDocument()

	/**
	 * The main document part with the styles and numbering parts its relationships point at.
	 *
	 * @param OoxmlPackage $package  The opened package.
	 * @param string       $mainPath The path of the main document part.
	 *
	 * @return DocumentPart|null Null when the main part is missing or unreadable.
	 *
	 * @spec openspec/specs/text-extraction-document/spec.md#requirement-content-comes-back-in-sections-under-their-heading-req-docx-001
	 */
	private function documentPart(OoxmlPackage $package, string $mainPath): ?DocumentPart {
		$document = $package->readXml(path: $mainPath);
		if ($document === null) {
			return null;
		}

		$relationships = $package->relationships(partPath: $mainPath);
		$styles = new RelatedPartLookup(relationships: $relationships, typeSuffix: '/styles', fallback: 'word/styles.xml');
		$numbering = new RelatedPartLookup(relationships: $relationships, typeSuffix: '/numbering', fallback: 'word/numbering.xml');
		return new DocumentPart(
			document: $document,
			styles: $this->relatedPart(package: $package, lookup: $styles),
			numbering: $this->relatedPart(package: $package, lookup: $numbering),
			relationships: $relationships
		);
	}//end documentPart()

	/**
	 * The part a relationship of the given type points at, else the conventional path.
	 *
	 * @param OoxmlPackage      $package The opened package.
	 * @param RelatedPartLookup $lookup  The owner's relationships, the type sought and the fallback path.
	 *
	 * @return DOMDocument|null
	 *
	 * @spec openspec/specs/text-extraction-document/spec.md#requirement-content-comes-back-in-sections-under-their-heading-req-docx-001
	 */
	private function relatedPart(OoxmlPackage $package, RelatedPartLookup $lookup): ?DOMDocument {
		foreach ($lookup->relationships as $relationship) {
			if ($relationship['external'] === false && str_ends_with($relationship['type'], $lookup->typeSuffix) === true) {
				return $package->readXml(path: $relationship['target']);
			}
		}

		return $package->readXml(path: $lookup->fallback);
	}//end relatedPart()

	/**
	 * The title in the core properties part, or ''.
	 *
	 * @param OoxmlPackage $package The opened package.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/text-extraction-document/spec.md#requirement-the-document-carries-a-title-req-docx-002
	 */
	private function coreTitle(OoxmlPackage $package): string {
		$core = $this->relatedPart(
			package: $package,
			lookup: new RelatedPartLookup(
				relationships: $package->relationships(partPath: ''),
				typeSuffix: '/core-properties',
				fallback: 'docProps/core.xml'
			)
		);

		return trim((string)$core?->getElementsByTagNameNS('*', 'title')->item(0)?->textContent);
	}//end coreTitle()
}//end class

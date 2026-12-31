<?php

/**
 * PdfPayloadStripper
 *
 * Removes the hidden payload of a PDF that is not page content: annotations
 * (form field widgets stay, without their actions), embedded files,
 * JavaScript, /OpenAction and /AA. Removal means the key or entry is gone,
 * never masked or emptied.
 *
 * One exception: in a document that declares PDF/A-3, an embedded file whose
 * /AFRelationship is /Source or /Data is the archival payload of the
 * container. It is kept together with its /AF association and listed in the
 * result, so a preserved attachment is never silent.
 *
 * Pure over the PDFDoc: it mutates objects through `add_object` and leaves
 * serialisation to {@see PdfReachableSerialiser}, which writes only what is
 * still referenced. The pages go to {@see PdfAnnotationStripper}, the
 * embedded files to {@see PdfEmbeddedFileStripper}; values are read through
 * {@see PdfValueReader}.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Files\Service\File\Pdf
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Pdf;

use ddn\sapp\PDFDoc;
use ddn\sapp\PDFObject;
use ddn\sapp\pdfvalue\PDFValueList;

/**
 * Strips annotations, embedded files, JavaScript and automatic actions.
 */
class PdfPayloadStripper {

	/**
	 * The /AFRelationship values that mark a PDF/A-3 archival attachment.
	 */
	public const PRESERVED_RELATIONSHIPS = ['Source', 'Data'];

	/**
	 * Reads values out of the document; it holds no state, so the stripper builds its own.
	 *
	 * @var PdfValueReader
	 */
	private readonly PdfValueReader $values;

	/**
	 * Build the stripper.
	 *
	 * @param PdfAnnotationStripper   $annotations   Strips each page's annotations and actions.
	 * @param PdfEmbeddedFileStripper $embeddedFiles Strips the embedded files.
	 */
	public function __construct(
		private readonly PdfAnnotationStripper $annotations = new PdfAnnotationStripper(),
		private readonly PdfEmbeddedFileStripper $embeddedFiles = new PdfEmbeddedFileStripper(),
	) {
		$this->values = new PdfValueReader();
	}//end __construct()

	/**
	 * Strip the payload from a parsed document.
	 *
	 * @param PDFDoc $doc       The document, mutated in place.
	 * @param bool   $isPdfA3   Whether the document declares PDF/A-3 (pdfaid:part 3).
	 *
	 * @return array{annotationsRemoved: int, embeddedFilesRemoved: int, javascriptRemoved: int,
	 *     openActionsRemoved: int, additionalActionsRemoved: int,
	 *     preservedAttachments: list<array{name: string, relationship: string}>} What was removed and kept.
	 */
	public function strip(PDFDoc $doc, bool $isPdfA3): array {
		$root = $this->values->rootObject(doc: $doc);
		$pass = new PdfStripPass(doc: $doc, associated: $this->associatedFiles(root: $root, isPdfA3: $isPdfA3));
		if ($root !== null) {
			$this->stripCatalog(pass: $pass, root: $root);
		}

		foreach ($this->values->pages(doc: $doc) as $page) {
			$this->annotations->stripPage(pass: $pass, page: $page);
		}

		return $pass->counts();

	}//end strip()

	/**
	 * Whether a document's XMP declares PDF/A part 3.
	 *
	 * @param string $bytes The PDF bytes.
	 *
	 * @return bool True when pdfaid:part is 3.
	 */
	public static function declaresPdfA3(string $bytes): bool {
		return preg_match('#pdfaid:part\s*(=\s*["\']\s*3\s*["\']|>\s*3\s*<)#', $bytes) === 1;

	}//end declaresPdfA3()

	/**
	 * The object ids the catalog /AF lists; only a PDF/A-3 keeps an attachment,
	 * so outside one nothing counts as associated.
	 *
	 * @param PDFObject|null $root    The catalog, or null when the document has none.
	 * @param bool           $isPdfA3 Whether the document declares PDF/A-3.
	 *
	 * @return list<int> The ids.
	 */
	private function associatedFiles(?PDFObject $root, bool $isPdfA3): array {
		if ($root === null || $isPdfA3 === false) {
			return [];
		}

		return $this->values->references(value: ($root->get_value()['AF'] ?? null));
	}//end associatedFiles()

	/**
	 * Strip the catalog: its actions, the JavaScript tree, the embedded files and /AF.
	 *
	 * @param PdfStripPass $pass The pass.
	 * @param PDFObject    $root The catalog.
	 *
	 * @return void
	 */
	private function stripCatalog(PdfStripPass $pass, PDFObject $root): void {
		$catalog = $root->get_value();
		$changed = self::stripActions(catalog: $catalog, pass: $pass);
		// A catalog without /Names reads as an empty dictionary, which changes nothing.
		[$kept, $namesChanged] = $this->stripNames(pass: $pass, value: ($catalog['Names'] ?? null));
		$filesChanged = self::replaceAssociatedFiles(catalog: $catalog, kept: $kept);
		foreach ($kept as $attachment) {
			$pass->preserve(attachment: $attachment);
		}

		if ($changed === true || $namesChanged === true || $filesChanged === true) {
			$pass->doc->add_object(pdf_object: $root);
		}

	}//end stripCatalog()

	/**
	 * Point the catalog's /AF at the kept attachments only, or drop it when none is kept.
	 *
	 * @param mixed                            $catalog The catalog dictionary, changed in place.
	 * @param array<int, array<string, mixed>> $kept    The kept attachments.
	 *
	 * @return bool Whether the catalog carried /AF, and so changed.
	 */
	private static function replaceAssociatedFiles(mixed $catalog, array $kept): bool {
		if (isset($catalog['AF']) === false) {
			return false;
		}

		$keptRefs = array_column($kept, 'reference');
		if ($keptRefs === []) {
			unset($catalog['AF']);
			return true;
		}

		$catalog['AF'] = new PDFValueList($keptRefs);
		return true;
	}//end replaceAssociatedFiles()

	/**
	 * Remove the catalog's OpenAction and additional actions, counting each.
	 *
	 * @param mixed        $catalog The catalog dictionary.
	 * @param PdfStripPass $pass    The pass, which counts the removals.
	 *
	 * @return bool Whether anything was removed.
	 */
	private static function stripActions(mixed $catalog, PdfStripPass $pass): bool {
		$changed = false;
		if (isset($catalog['OpenAction']) === true) {
			unset($catalog['OpenAction']);
			$pass->count(kind: 'openActionsRemoved');
			$changed = true;
		}

		return $pass->dropAdditionalActions(value: $catalog) || $changed;
	}//end stripActions()

	/**
	 * Remove the JavaScript name tree and the embedded files a PDF/A-3 does not keep, counting each.
	 *
	 * @param PdfStripPass $pass  The pass.
	 * @param mixed        $value The catalog's Names value.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: bool} The kept attachments and whether anything changed.
	 */
	private function stripNames(PdfStripPass $pass, mixed $value): array {
		[$names, $namesObject] = $this->values->dictionary(doc: $pass->doc, value: $value);
		if ($names === null) {
			return [[], false];
		}

		$changed = $this->dropJavaScriptTree(pass: $pass, names: $names);
		$kept    = $this->embeddedFiles->stripEmbeddedFiles(pass: $pass, names: $names);
		if ($namesObject !== null) {
			$pass->doc->add_object(pdf_object: $namesObject);
		}

		return [($kept ?? []), ($changed === true || $kept !== null)];
	}//end stripNames()

	/**
	 * Remove the JavaScript name tree, counting its scripts (at least one).
	 *
	 * @param PdfStripPass $pass  The pass.
	 * @param mixed        $names The Names dictionary, changed in place.
	 *
	 * @return bool Whether the tree was removed.
	 */
	private function dropJavaScriptTree(PdfStripPass $pass, mixed $names): bool {
		if (isset($names['JavaScript']) === false) {
			return false;
		}

		$pass->count(kind: 'javascriptRemoved', amount: max(1, count($this->values->namePairs(doc: $pass->doc, node: $names['JavaScript']))));
		unset($names['JavaScript']);
		return true;
	}//end dropJavaScriptTree()
}//end class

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
 * still referenced.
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
use ddn\sapp\pdfvalue\PDFValueObject;

/**
 * Strips annotations, embedded files, JavaScript and automatic actions.
 */
class PdfPayloadStripper {

	/**
	 * The /AFRelationship values that mark a PDF/A-3 archival attachment.
	 */
	public const PRESERVED_RELATIONSHIPS = ['Source', 'Data'];

	/**
	 * Reads dictionaries, references and names out of the parsed document.
	 *
	 * @var PdfObjectReader
	 */
	private readonly PdfObjectReader $reader;

	/**
	 * Sorts the embedded files into archival attachments and removable ones.
	 *
	 * @var PdfArchivalAttachments
	 */
	private readonly PdfArchivalAttachments $attachments;

	/**
	 * Build the stripper.
	 */
	public function __construct() {
		$this->reader      = new PdfObjectReader();
		$this->attachments = new PdfArchivalAttachments(reader: $this->reader);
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
		$root = $this->reader->rootObject(doc: $doc);
		$pass = new PdfStripPass(doc: $doc, associated: $this->associatedFiles(root: $root, isPdfA3: $isPdfA3));
		if ($root !== null) {
			$this->stripCatalog(pass: $pass, root: $root);
		}

		foreach ($this->reader->pages(doc: $doc) as $page) {
			$this->stripPage(pass: $pass, page: $page);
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

		return $this->reader->references(value: ($root->get_value()['AF'] ?? null));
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

		return self::dropAdditionalActions(value: $catalog, pass: $pass) || $changed;
	}//end stripActions()

	/**
	 * Remove a dictionary's additional actions (/AA), counting them.
	 *
	 * @param mixed        $value The dictionary, changed in place.
	 * @param PdfStripPass $pass  The pass, which counts the removal.
	 *
	 * @return bool Whether /AA was removed.
	 */
	private static function dropAdditionalActions(mixed $value, PdfStripPass $pass): bool {
		if (isset($value['AA']) === false) {
			return false;
		}

		unset($value['AA']);
		$pass->count(kind: 'additionalActionsRemoved');
		return true;
	}//end dropAdditionalActions()

	/**
	 * Remove the JavaScript name tree and the embedded files a PDF/A-3 does not keep, counting each.
	 *
	 * @param PdfStripPass $pass  The pass.
	 * @param mixed        $value The catalog's Names value.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: bool} The kept attachments and whether anything changed.
	 */
	private function stripNames(PdfStripPass $pass, mixed $value): array {
		[$names, $namesObject] = $this->reader->dictionary(doc: $pass->doc, value: $value);
		if ($names === null) {
			return [[], false];
		}

		$changed = $this->dropJavaScriptTree(pass: $pass, names: $names);
		$kept    = $this->stripEmbeddedFiles(pass: $pass, names: $names);
		if ($namesObject !== null) {
			$pass->doc->add_object(pdf_object: $namesObject);
		}

		return [($kept ?? []), ($changed === true || $kept !== null)];
	}//end stripNames()

	/**
	 * Keep only the archival embedded files of a Names dictionary, counting the rest.
	 *
	 * @param PdfStripPass $pass  The pass.
	 * @param mixed        $names The Names dictionary, changed in place.
	 *
	 * @return array<int, array<string, mixed>>|null The kept attachments, or null when it has no EmbeddedFiles.
	 */
	private function stripEmbeddedFiles(PdfStripPass $pass, mixed $names): ?array {
		if (isset($names['EmbeddedFiles']) === false) {
			return null;
		}

		[$kept, $removed] = $this->attachments->partition(pass: $pass, node: $names['EmbeddedFiles']);
		$pass->count(kind: 'embeddedFilesRemoved', amount: $removed);
		$this->replaceEmbeddedFiles(names: $names, kept: $kept);
		return $kept;
	}//end stripEmbeddedFiles()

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

		$pass->count(kind: 'javascriptRemoved', amount: max(1, count($this->reader->namePairs(doc: $pass->doc, node: $names['JavaScript']))));
		unset($names['JavaScript']);
		return true;
	}//end dropJavaScriptTree()

	/**
	 * Point /EmbeddedFiles at the kept attachments only, or drop it when none is kept.
	 *
	 * @param mixed                            $names The Names dictionary, changed in place.
	 * @param array<int, array<string, mixed>> $kept  The kept attachments.
	 *
	 * @return void
	 */
	private function replaceEmbeddedFiles(mixed $names, array $kept): void {
		if ($kept === []) {
			unset($names['EmbeddedFiles']);
			return;
		}

		$names['EmbeddedFiles'] = new PDFValueObject(['Names' => new PDFValueList($this->attachments->pairValues(kept: $kept))]);
	}//end replaceEmbeddedFiles()

	/**
	 * Strip one page: non-widget annotations go, widgets lose their actions, /AA goes.
	 *
	 * @param PdfStripPass $pass The pass.
	 * @param PDFObject    $page The page.
	 *
	 * @return void
	 */
	private function stripPage(PdfStripPass $pass, PDFObject $page): void {
		$value   = $page->get_value();
		$changed = self::dropAdditionalActions(value: $value, pass: $pass);
		if (isset($value['Annots']) === true) {
			$this->stripAnnotations(pass: $pass, value: $value);
			$changed = true;
		}

		if ($changed === true) {
			$pass->doc->add_object(pdf_object: $page);
		}

	}//end stripPage()

	/**
	 * Remove a page's annotations except form field widgets, which are disarmed and kept.
	 *
	 * @param PdfStripPass $pass  The pass.
	 * @param mixed        $value The page dictionary, changed in place; it carries /Annots.
	 *
	 * @return void
	 */
	private function stripAnnotations(PdfStripPass $pass, mixed $value): void {
		$widgets = $this->keptWidgets(pass: $pass, annots: $value['Annots']);
		if ($widgets === []) {
			unset($value['Annots']);
			return;
		}

		$value['Annots'] = new PDFValueList(array_map(static fn (int $oid): string => $oid . ' 0 R', $widgets));
	}//end stripAnnotations()

	/**
	 * Disarm the form field widgets among a page's annotations and count the others as removed.
	 *
	 * @param PdfStripPass $pass   The pass.
	 * @param mixed        $annots The page's /Annots value.
	 *
	 * @return array<int, int> The object ids of the widgets kept.
	 */
	private function keptWidgets(PdfStripPass $pass, mixed $annots): array {
		$widgets = [];
		foreach ($this->reader->references(value: $annots) as $oid) {
			$annotation = $pass->doc->get_object($oid);
			if ($annotation instanceof PDFObject && $this->isWidget(annotation: $annotation) === true) {
				$this->disarmWidget(pass: $pass, widget: $annotation);
				$widgets[] = $oid;
				continue;
			}

			$pass->count(kind: 'annotationsRemoved');
		}

		return $widgets;
	}//end keptWidgets()

	/**
	 * Whether an annotation object is a form field widget.
	 *
	 * @param PDFObject $annotation The annotation object.
	 *
	 * @return bool
	 */
	private function isWidget(PDFObject $annotation): bool {
		return $this->reader->name(value: $annotation->get_value()['Subtype'] ?? null) === 'Widget';
	}//end isWidget()

	/**
	 * A form field widget keeps its appearance but loses /AA and a JavaScript /A.
	 *
	 * @param PdfStripPass $pass   The pass.
	 * @param PDFObject    $widget The widget annotation.
	 *
	 * @return void
	 */
	private function disarmWidget(PdfStripPass $pass, PDFObject $widget): void {
		$value        = $widget->get_value();
		$actions      = self::dropAdditionalActions(value: $value, pass: $pass);
		$javaScript   = $this->dropJavaScriptAction(pass: $pass, value: $value);
		if ($actions === true || $javaScript === true) {
			$pass->doc->add_object(pdf_object: $widget);
		}

	}//end disarmWidget()

	/**
	 * Remove a JavaScript /A action, counting it; any other action stays.
	 *
	 * @param PdfStripPass $pass  The pass.
	 * @param mixed        $value The annotation dictionary, changed in place.
	 *
	 * @return bool Whether the action was removed.
	 */
	private function dropJavaScriptAction(PdfStripPass $pass, mixed $value): bool {
		if (isset($value['A']) === false) {
			return false;
		}

		[$action] = $this->reader->dictionary(doc: $pass->doc, value: $value['A']);
		if ($action === null || $this->reader->name(value: $action['S'] ?? null) !== 'JavaScript') {
			return false;
		}

		unset($value['A']);
		$pass->count(kind: 'javascriptRemoved');
		return true;
	}//end dropJavaScriptAction()
}//end class

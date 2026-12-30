<?php

/**
 * PdfValueReader
 *
 * Reads values out of a parsed PDF for the payload strippers: dictionaries
 * inline or behind a reference, the object ids a value references, names,
 * text, name trees, the catalog and the pages. Reads only; it never mutates
 * the document.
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
use ReflectionClass;

/**
 * Reads dictionaries, references, names, name trees, the catalog and the pages of a PDF.
 */
final class PdfValueReader {

	/**
	 * A dictionary value, inline or behind a reference, and the object that holds it.
	 *
	 * @param PDFDoc $doc   The document.
	 * @param mixed  $value The value or a reference (object, or "n 0 R" string).
	 *
	 * @return array{0: mixed, 1: PDFObject|null} The dictionary (null when none) and its indirect object.
	 */
	public function dictionary(PDFDoc $doc, mixed $value): array {
		if ($value instanceof PDFValueObject) {
			return [$value, null];
		}

		$oid = $this->references(value: $value)[0] ?? null;
		if ($oid === null) {
			return [null, null];
		}

		return $this->indirectDictionary(doc: $doc, oid: $oid);
	}//end dictionary()

	/**
	 * The object ids a value references directly.
	 *
	 * @param mixed $value A reference, a list of references or a "n 0 R" string.
	 *
	 * @return list<int> The ids.
	 */
	public function references(mixed $value): array {
		if (is_string($value) === true) {
			preg_match_all('/(\d+)\s+\d+\s+R\b/', $value, $matches);
			return array_map('intval', $matches[1]);
		}

		if (is_object($value) === false || method_exists($value, 'get_object_referenced') === false) {
			return [];
		}

		$ids = $value->get_object_referenced();
		if ($ids === false) {
			return [];
		}

		return array_values(array_map('intval', (array) $ids));

	}//end references()

	/**
	 * A name value without its slash.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The name, or null.
	 */
	public function name(mixed $value): ?string {
		if ($value === null || $value === false) {
			return null;
		}

		return ltrim(trim((string) $value), '/');

	}//end name()

	/**
	 * A string value as text, without its delimiters.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The text.
	 */
	public function text(mixed $value): string {
		if (is_object($value) === true && method_exists($value, 'val') === true) {
			$raw = $value->val();
			if (is_string($raw) === true) {
				return $raw;
			}
		}

		return trim((string) $value, '()');

	}//end text()

	/**
	 * The flat [key, value] pairs of a name tree, following /Kids.
	 *
	 * @param PDFDoc $doc  The document.
	 * @param mixed  $node The root node of the tree (inline or referenced).
	 *
	 * @return list<array{0: string, 1: mixed}> The pairs.
	 */
	public function namePairs(PDFDoc $doc, mixed $node): array {
		return $this->treePairs(doc: $doc, node: new PdfNameTreeNode(node: $node));

	}//end namePairs()

	/**
	 * The flat [key, value] pairs below one node of a name tree, following /Kids up to `PdfNameTreeNode::MAX_DEPTH`.
	 *
	 * @param PDFDoc          $doc  The document.
	 * @param PdfNameTreeNode $node The node and its depth.
	 *
	 * @return list<array{0: string, 1: mixed}> The pairs.
	 */
	private function treePairs(PDFDoc $doc, PdfNameTreeNode $node): array {
		[$dict] = $this->dictionary(doc: $doc, value: $node->node);
		if ($dict === null || $node->tooDeep() === true) {
			return [];
		}

		$pairs = $this->leafPairs(dict: $dict);
		foreach ($this->references(value: ($dict['Kids'] ?? null)) as $kid) {
			$pairs = array_merge($pairs, $this->treePairs(doc: $doc, node: $node->kid(oid: $kid)));
		}

		return $pairs;

	}//end treePairs()

	/**
	 * The catalog object.
	 *
	 * @param PDFDoc $doc The document.
	 *
	 * @return PDFObject|null The catalog.
	 */
	public function rootObject(PDFDoc $doc): ?PDFObject {
		$trailer = (new PdfReachableSerialiser())->trailerOf(doc: $doc);
		$oid     = $this->references(value: ($trailer['Root'] ?? null))[0] ?? null;
		if ($oid === null) {
			return null;
		}

		$object = $doc->get_object($oid);
		if (($object instanceof PDFObject) === false) {
			return null;
		}

		return $object;

	}//end rootObject()

	/**
	 * Every page object of the document.
	 *
	 * @param PDFDoc $doc The document.
	 *
	 * @return list<PDFObject> The pages.
	 */
	public function pages(PDFDoc $doc): array {
		$pages = [];
		$max = (int) (new ReflectionClass(PDFDoc::class))->getProperty('_max_oid')->getValue($doc);
		for ($oid = 1; $oid <= $max; $oid++) {
			$object = $doc->get_object($oid);
			if (($object instanceof PDFObject) === false) {
				continue;
			}

			$value = $object->get_value();
			if ($value instanceof PDFValueObject && $this->name(value: $value['Type'] ?? null) === 'Page') {
				$pages[] = $object;
			}
		}

		return $pages;

	}//end pages()

	/**
	 * The dictionary an indirect object holds, and the object.
	 *
	 * @param PDFDoc $doc The document.
	 * @param int    $oid The object id.
	 *
	 * @return array{0: mixed, 1: PDFObject|null} The dictionary (null when none) and the object (null when missing).
	 */
	private function indirectDictionary(PDFDoc $doc, int $oid): array {
		$object = $doc->get_object($oid);
		if (($object instanceof PDFObject) === false) {
			return [null, null];
		}

		$inner = $object->get_value();
		if (($inner instanceof PDFValueObject) === false) {
			return [null, $object];
		}

		return [$inner, $object];
	}//end indirectDictionary()

	/**
	 * The [key, value] pairs a name-tree node lists itself under /Names.
	 *
	 * @param mixed $dict The node dictionary.
	 *
	 * @return list<array{0: string, 1: mixed}> The pairs.
	 */
	private function leafPairs(mixed $dict): array {
		$names = ($dict['Names'] ?? null);
		if (($names instanceof PDFValueList) === false) {
			return [];
		}

		$items = array_values((array) $names->val());
		$count = count($items);
		$pairs = [];
		for ($i = 0; $i + 1 < $count; $i += 2) {
			$pairs[] = [$this->text(value: $items[$i]), $items[$i + 1]];
		}

		return $pairs;
	}//end leafPairs()
}//end class

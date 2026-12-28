<?php

/**
 * Replaces whole PDF pages by a uniform fill.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use ddn\sapp\pdfvalue\PDFValueObject;
use ddn\sapp\pdfvalue\PDFValueReference;
use ddn\sapp\PDFDoc;
use ddn\sapp\PDFObject;

/**
 * Blanks the pages a full-page region covers, whatever they hold.
 *
 * A page is rewritten with only its geometry kept (its boxes, rotation and
 * parent, so it keeps its size and place), no resources and one content
 * stream that paints the page opaque black. Every object only the blanked
 * pages reached (their content streams, fonts, images, form XObjects,
 * annotations, thumbnails) is emptied under its own id, and so are the
 * object streams, whose objects the rebuild writes out one by one anyway.
 * The original text, vectors and images of a blanked page are therefore
 * absent from the rebuilt document, not merely unreferenced. An object
 * another page or the document still reaches is kept as it is.
 *
 * Known limit: a tagged PDF's structure tree is kept, so alternate text it
 * holds for elements of a blanked page survives there.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
class PdfPageBlanker {

	/**
	 * The page entries a blanked page keeps: its geometry and its place in the page tree.
	 */
	private const KEPT_ENTRIES = ['Type', 'Parent', 'MediaBox', 'CropBox', 'BleedBox', 'TrimBox', 'ArtBox', 'Rotate', 'UserUnit'];

	/**
	 * The object types that are never emptied: the document's skeleton.
	 */
	private const SKELETON = ['Catalog', 'Pages', 'Page'];

	/**
	 * The content of a blanked page: an opaque black rectangle larger than any page box.
	 */
	private const FILL = "q 0 g -100000 -100000 200000 200000 re f Q";

	/**
	 * How far from the page edge a box may stop and still cover the page, in page fractions.
	 */
	private const EDGE = 0.001;

	/**
	 * Whether a region covers its whole page.
	 *
	 * @param ImageRegion $region The region, its box relative to the page.
	 *
	 * @return bool True when the box reaches every edge.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public static function coversThePage(ImageRegion $region): bool {
		$box = $region->box;

		return $box['x'] <= self::EDGE
			&& $box['y'] <= self::EDGE
			&& ($box['x'] + $box['w']) >= (1.0 - self::EDGE)
			&& ($box['y'] + $box['h']) >= (1.0 - self::EDGE);
	}//end coversThePage()

	/**
	 * Split regions grouped by page into the pages to blank and the pages to burn.
	 *
	 * @param array<int, list<ImageRegion>> $regionsByPage The regions per 1-based page.
	 *
	 * @return array{0: list<int>, 1: array<int, list<ImageRegion>>} The pages a full-page region covers, and the regions of the other pages.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function split(array $regionsByPage): array {
		$blanked = [];
		foreach ($regionsByPage as $page => $regions) {
			if (array_filter($regions, [self::class, 'coversThePage']) !== []) {
				$blanked[] = $page;
				unset($regionsByPage[$page]);
			}
		}

		return [$blanked, $regionsByPage];
	}//end split()

	/**
	 * Blank the pages and empty what only they reached.
	 *
	 * @param PDFDoc    $doc   The document, changed in place.
	 * @param list<int> $pages The 1-based pages to blank; each must exist.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function blank(PDFDoc $doc, array $pages): void {
		if ($pages === []) {
			return;
		}

		$pageObjects = $this->pageObjects(doc: $doc, pages: $pages);
		$reached     = [];
		foreach ($pageObjects as $object) {
			$reached = $this->reachedFromPage(doc: $doc, page: $object, into: $reached);
		}

		foreach ($pageObjects as $object) {
			$doc->add_object($this->blankPage(doc: $doc, page: $object));
		}

		$this->emptyObjects(doc: $doc, oids: $this->onlyReached(doc: $doc, candidates: $reached));
		$this->emptyObjects(doc: $doc, oids: $this->objectStreams(doc: $doc));
	}//end blank()

	/**
	 * The page objects of the 1-based pages that exist.
	 *
	 * @param PDFDoc    $doc   The document.
	 * @param list<int> $pages The 1-based pages.
	 *
	 * @return list<PDFObject> The pages.
	 */
	private function pageObjects(PDFDoc $doc, array $pages): array {
		return array_values(
			array_filter(
				array_map(static fn (int $page): mixed => $doc->get_page($page - 1), $pages),
				static fn (mixed $object): bool => $object instanceof PDFObject
			)
		);
	}//end pageObjects()

	/**
	 * Replace objects by empty ones under their own ids.
	 *
	 * @param PDFDoc    $doc  The document, changed in place.
	 * @param list<int> $oids The ids to empty.
	 *
	 * @return void
	 */
	private function emptyObjects(PDFDoc $doc, array $oids): void {
		foreach ($oids as $oid) {
			$doc->add_object(new PDFObject($oid, []));
		}
	}//end emptyObjects()

	/**
	 * The ids of the document's object streams.
	 *
	 * @param PDFDoc $doc The document.
	 *
	 * @return list<int> The ids.
	 */
	private function objectStreams(PDFDoc $doc): array {
		$streams = [];
		foreach ($doc->get_object_iterator(true) as $oid => $object) {
			if (($object instanceof PDFObject) === true && $this->type(object: $object) === 'ObjStm') {
				$streams[] = $oid;
			}
		}

		return $streams;
	}//end objectStreams()

	/**
	 * Every object a page reaches through its entries, its parent excluded.
	 *
	 * @param PDFDoc           $doc  The document.
	 * @param PDFObject        $page The page.
	 * @param array<int, true> $into The ids already reached.
	 *
	 * @return array<int, true> The ids reached.
	 */
	private function reachedFromPage(PDFDoc $doc, PDFObject $page, array $into): array {
		$value = $page->get_value();
		foreach ((array)$value->get_keys() as $key) {
			if ($key !== 'Parent') {
				$into = $this->reach(doc: $doc, from: $this->references(text: (string)$value[$key]), into: $into);
			}
		}

		return $into;
	}//end reachedFromPage()

	/**
	 * The page rewritten with its geometry, no resources and the fill as its content.
	 *
	 * @param PDFDoc    $doc  The document.
	 * @param PDFObject $page The page.
	 *
	 * @return PDFObject The replacement under the same object id.
	 */
	private function blankPage(PDFDoc $doc, PDFObject $page): PDFObject {
		$content = $doc->create_object(['Length' => strlen(self::FILL)]);
		$content->set_stream(self::FILL, true);

		$value = $page->get_value();
		$fields = [];
		foreach (self::KEPT_ENTRIES as $key) {
			if (isset($value[$key]) === true) {
				$fields[$key] = $value[$key];
			}
		}

		$fields['Resources'] = new PDFValueObject();
		$fields['Contents'] = new PDFValueReference($content->get_oid());

		return new PDFObject($page->get_oid(), $fields);
	}//end blankPage()

	/**
	 * Every object reachable from some ids, the document's skeleton excluded.
	 *
	 * @param PDFDoc            $doc  The document.
	 * @param list<int>         $from The ids to start from.
	 * @param array<int, true>  $into The ids already reached.
	 *
	 * @return array<int, true> The ids reached.
	 */
	private function reach(PDFDoc $doc, array $from, array $into): array {
		$queue = $from;
		while ($queue !== []) {
			$oid    = array_pop($queue);
			$object = match (isset($into[$oid])) { true => null, false => $this->walkable(doc: $doc, oid: $oid) };
			if ($object === null) {
				continue;
			}

			$into[$oid] = true;
			array_push($queue, ...$this->references(text: (string)$object->get_value()));
		}

		return $into;
	}//end reach()

	/**
	 * The object behind an id when the walk goes through it: a real object outside the document's skeleton.
	 *
	 * @param PDFDoc $doc The document.
	 * @param int    $oid The object's id.
	 *
	 * @return PDFObject|null The object, or null when it is missing or part of the skeleton.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	private function walkable(PDFDoc $doc, int $oid): ?PDFObject {
		$object = $doc->get_object($oid);
		if (($object instanceof PDFObject) === false || in_array($this->type(object: $object), self::SKELETON, true) === true) {
			return null;
		}

		return $object;
	}//end walkable()

	/**
	 * The candidates nothing outside them still reaches.
	 *
	 * Every other object of the document is a root, so an object a kept page,
	 * the catalog or even an unused object points to stays.
	 *
	 * @param PDFDoc           $doc        The document, with the pages already blanked.
	 * @param array<int, true> $candidates The ids the blanked pages reached.
	 *
	 * @return list<int> The ids to empty.
	 */
	private function onlyReached(PDFDoc $doc, array $candidates): array {
		$kept = $this->keptAmong(doc: $doc, candidates: $candidates);

		return array_keys(array_diff_key($candidates, $kept));
	}//end onlyReached()

	/**
	 * Every id the objects outside the candidates reference.
	 *
	 * @param PDFDoc           $doc        The document.
	 * @param array<int, true> $candidates The ids the blanked pages reached.
	 *
	 * @return list<int> The ids.
	 */
	private function rootReferences(PDFDoc $doc, array $candidates): array {
		$queue = [];
		foreach ($doc->get_object_iterator(true) as $oid => $object) {
			if (($object instanceof PDFObject) === true && isset($candidates[$oid]) === false) {
				array_push($queue, ...$this->references(text: (string)$object->get_value()));
			}
		}

		return $queue;
	}//end rootReferences()

	/**
	 * The candidates an object outside them reaches, directly or through other candidates.
	 *
	 * @param PDFDoc           $doc        The document.
	 * @param array<int, true> $candidates The ids the blanked pages reached.
	 *
	 * @return array<int, true> The candidates to keep.
	 */
	private function keptAmong(PDFDoc $doc, array $candidates): array {
		$kept  = [];
		$queue = $this->rootReferences(doc: $doc, candidates: $candidates);
		while ($queue !== []) {
			$oid = array_pop($queue);
			if (isset($candidates[$oid]) === false || isset($kept[$oid]) === true) {
				continue;
			}

			$kept[$oid] = true;
			array_push($queue, ...$this->referencesOf(doc: $doc, oid: $oid));
		}

		return $kept;
	}//end keptAmong()

	/**
	 * The object ids one object references, or none when the id holds no object.
	 *
	 * @param PDFDoc $doc The document.
	 * @param int    $oid The object id.
	 *
	 * @return list<int> The ids.
	 */
	private function referencesOf(PDFDoc $doc, int $oid): array {
		$object = $doc->get_object($oid);
		if (($object instanceof PDFObject) === false) {
			return [];
		}

		return $this->references(text: (string)$object->get_value());
	}//end referencesOf()

	/**
	 * The object ids a serialised value references.
	 *
	 * Read from the text, so a reference nested in any dictionary or array is
	 * found; a string that merely looks like a reference can only keep an
	 * object or add one that nothing else reaches.
	 *
	 * @param string $text The serialised value.
	 *
	 * @return list<int> The ids.
	 */
	private function references(string $text): array {
		preg_match_all('/\b(\d+)\s+\d+\s+R\b/', $text, $matches);

		return array_map('intval', $matches[1]);
	}//end references()

	/**
	 * The `Type` name of an object, without its slash.
	 *
	 * @param PDFObject $object The object.
	 *
	 * @return string The type, or an empty text.
	 */
	private function type(PDFObject $object): string {
		$value = $object->get_value();
		if (($value instanceof PDFValueObject) === false || isset($value['Type']) === false) {
			return '';
		}

		return ltrim(trim((string)$value['Type']), '/');
	}//end type()
}//end class

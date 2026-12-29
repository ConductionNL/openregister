<?php

/**
 * PdfReachableSerialiser
 *
 * Writes a parsed PDF out as one full save holding only the objects still
 * reachable from the trailer's /Root and /Info. Earlier revisions, their
 * cross-reference sections and every object nothing refers to any more (an
 * embedded file whose name-tree entry was removed, an old object stream) are
 * absent from the output, not just unreferenced. The output has a classic
 * cross-reference table and a fresh trailer.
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
use ReflectionClass;
use RuntimeException;

/**
 * Full save of the reachable objects only.
 */
class PdfReachableSerialiser {

	/**
	 * The trailer dictionary of a parsed document, or null.
	 *
	 * @param PDFDoc $doc The document.
	 *
	 * @return mixed The trailer value.
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public function trailerOf(PDFDoc $doc): mixed {
		return (new ReflectionClass(PDFDoc::class))->getProperty('_pdf_trailer_object')->getValue($doc);

	}//end trailerOf()

	/**
	 * Serialise the document.
	 *
	 * @param PDFDoc $doc The document.
	 *
	 * @return string The PDF bytes.
	 *
	 * @throws RuntimeException When the document has no catalog.
	 */
	public function serialise(PDFDoc $doc): string {
		$trailer = $this->trailerOf(doc: $doc);
		$refs    = [
			'root' => $this->firstReference(value: $trailer['Root'] ?? null),
			'info' => $this->firstReference(value: $trailer['Info'] ?? null),
		];
		if ($trailer === null || $refs['root'] === null) {
			throw new RuntimeException(message: 'The PDF has no catalog to serialise from');
		}

		$body    = $this->body(doc: $doc, ids: $this->reachable(doc: $doc, start: array_values(array_filter($refs))));
		$refs   += ['size' => max(array_keys($body['offsets'])) + 1];
		$entries = array_merge(self::trailerEntries(refs: $refs, offsets: $body['offsets']), self::idEntry(trailer: $trailer));

		return $body['bytes'] . self::xrefTable(offsets: $body['offsets'], size: $refs['size'])
			. "trailer\n<< " . implode(' ', $entries) . " >>\nstartxref\n" . strlen($body['bytes']) . "\n%%EOF\n";

	}//end serialise()

	/**
	 * The header and every given object, each at the byte offset recorded for it.
	 *
	 * @param PDFDoc    $doc The document.
	 * @param list<int> $ids The object ids to write, in order.
	 *
	 * @return array{bytes: string, offsets: array<int, int>} The bytes and each object's offset, by id.
	 */
	private function body(PDFDoc $doc, array $ids): array {
		$out     = '%' . self::versionOf(doc: $doc) . "\n%\xE2\xE3\xCF\xD3\n";
		$offsets = [];
		foreach ($ids as $oid) {
			$offsets[$oid] = strlen($out);
			$out          .= $doc->get_object($oid)->to_pdf_entry();
		}

		return ['bytes' => $out, 'offsets' => $offsets];
	}//end body()

	/**
	 * The trailer's /Size and /Root entries, and /Info when the info object was written.
	 *
	 * @param array{root: int, info: int|null, size: int} $refs    The catalog and info ids and the xref size.
	 * @param array<int, int>                            $offsets The byte offset of each written object, by id.
	 *
	 * @return list<string>
	 */
	private static function trailerEntries(array $refs, array $offsets): array {
		$entries = ['/Size ' . $refs['size'], '/Root ' . $refs['root'] . ' 0 R'];
		if (self::isWritten(oid: $refs['info'], offsets: $offsets) === true) {
			$entries[] = '/Info ' . (string) $refs['info'] . ' 0 R';
		}

		return $entries;
	}//end trailerEntries()

	/**
	 * Whether an object id was written to the output.
	 *
	 * @param int|null        $oid     The object id, or null.
	 * @param array<int, int> $offsets The byte offset of each written object, by id.
	 *
	 * @return bool
	 */
	private static function isWritten(?int $oid, array $offsets): bool {
		return $oid !== null && isset($offsets[$oid]) === true;
	}//end isWritten()

	/**
	 * The trailer's /ID entry, kept as written, or none when the trailer has no /ID.
	 *
	 * @param mixed $trailer The trailer dictionary.
	 *
	 * @return list<string>
	 */
	private static function idEntry(mixed $trailer): array {
		if (isset($trailer['ID']) === true) {
			return ['/ID ' . trim((string) $trailer['ID'])];
		}

		return [];
	}//end idEntry()

	/**
	 * The document's PDF version string, or PDF-1.7 when it does not read as one.
	 *
	 * @param PDFDoc $doc The document.
	 *
	 * @return string Such as `PDF-1.4`.
	 */
	private static function versionOf(PDFDoc $doc): string {
		$version = (string) (new ReflectionClass(PDFDoc::class))->getProperty('_pdf_version_string')->getValue($doc);
		if (preg_match('/^PDF-\d\.\d$/', $version) !== 1) {
			return 'PDF-1.7';
		}

		return $version;
	}//end versionOf()

	/**
	 * The cross-reference section: one entry per object id below the size, free where no object was written.
	 *
	 * @param array<int, int> $offsets The byte offset of each written object, by id.
	 * @param int             $size    One past the highest object id.
	 *
	 * @return string
	 */
	private static function xrefTable(array $offsets, int $size): string {
		$xref = "xref\n0 " . $size . "\n" . "0000000000 65535 f \n";
		for ($oid = 1; $oid < $size; $oid++) {
			if (isset($offsets[$oid]) === true) {
				$xref .= sprintf("%010d 00000 n \n", $offsets[$oid]);
				continue;
			}

			$xref .= "0000000000 65535 f \n";
		}

		return $xref;
	}//end xrefTable()

	/**
	 * The object ids reachable from the start ids, ascending.
	 *
	 * An id the document does not hold is looked up once, marked false and left out.
	 *
	 * @param PDFDoc    $doc   The document.
	 * @param list<int> $start The ids to start from.
	 *
	 * @return list<int> The reachable ids.
	 */
	private function reachable(PDFDoc $doc, array $start): array {
		$seen = [];
		$queue = $start;
		while ($queue !== []) {
			$oid = array_shift($queue);
			if (isset($seen[$oid]) === false) {
				$next       = self::referencesOf(doc: $doc, oid: $oid);
				$seen[$oid] = ($next !== null);
				$queue      = array_merge($queue, ($next ?? []));
			}
		}

		$ids = array_keys(array_filter($seen));
		sort($ids);

		return $ids;
	}//end reachable()

	/**
	 * The ids an object refers to, or null when the document does not hold it.
	 *
	 * @param PDFDoc $doc The document.
	 * @param int    $oid The object id.
	 *
	 * @return list<int>|null The referenced ids, or null for a missing object.
	 */
	private static function referencesOf(PDFDoc $doc, int $oid): ?array {
		$object = self::objectOf(doc: $doc, oid: $oid);
		if ($object === null) {
			return null;
		}

		return self::referencedIds(object: $object);
	}//end referencesOf()

	/**
	 * The object with this id when the document holds it, else null.
	 *
	 * @param PDFDoc $doc The document.
	 * @param int    $oid The object id.
	 *
	 * @return object|null The object.
	 */
	private static function objectOf(PDFDoc $doc, int $oid): ?object {
		$object = $doc->get_object($oid);
		if ($object === false) {
			return null;
		}

		return $object;
	}//end objectOf()

	/**
	 * The ids of the objects an object refers to, in the order it names them.
	 *
	 * An id already seen is skipped when the queue reaches it, so the list may repeat ids.
	 *
	 * @param object $object The PDF object.
	 *
	 * @return list<int>
	 */
	private static function referencedIds(object $object): array {
		preg_match_all('/(\d+)\s+(\d+)\s+R\b/', (string) $object->get_value(), $matches);

		return array_map('intval', $matches[1]);
	}//end referencedIds()

	/**
	 * The object id a reference value points at.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|null The id.
	 */
	private function firstReference(mixed $value): ?int {
		$oid = self::referenced(value: $value);
		if ($oid === false || is_array($oid) === true) {
			return null;
		}

		return (int) $oid;

	}//end firstReference()

	/**
	 * What a reference value points at as the library reads it, or false when the value is no reference.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed An id, a list of ids, or false.
	 */
	private static function referenced(mixed $value): mixed {
		if (is_object($value) === false || method_exists($value, 'get_object_referenced') === false) {
			return false;
		}

		return $value->get_object_referenced();
	}//end referenced()
}//end class

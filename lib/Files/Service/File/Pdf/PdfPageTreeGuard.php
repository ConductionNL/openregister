<?php

/**
 * PdfPageTreeGuard
 *
 * Loads untrusted PDF bytes through sapp only after checking that the page
 * tree is a tree. sapp's PDFDoc::from_string walks /Pages -> /Kids
 * recursively with no visited set, so a /Kids array that points back at an
 * ancestor (or at itself) recurses until memory_limit: a PHP fatal that no
 * try/catch can turn into a refusal. This guard walks the same tree
 * iteratively, with sapp's own xref and object reader, and refuses a node
 * reached twice before sapp ever sees the bytes.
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
use ddn\sapp\PDFUtilFnc;

/**
 * Refuses a PDF whose page tree is not a tree, then loads it with sapp.
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md#requirement-a-pdf-whose-page-tree-is-not-a-tree-must-be-refused-not-crash-the-request
 *
 * @SuppressWarnings(PHPMD.StaticAccess) sapp only offers parsing as static helpers.
 * @SuppressWarnings(PHPMD.ErrorControlOperator) Reads untrusted bytes; a false result is checked, @ silences sapp's warnings.
 * @SuppressWarnings(PHPMD.UnusedPrivateMethod) isTree() calls the walk methods on the instance it creates; PHPMD only sees $this-> calls.
 */
final class PdfPageTreeGuard {

	/**
	 * Read state of one check: the bytes and their xref table.
	 *
	 * @param string $bytes The PDF.
	 * @param array  $xref  The xref table.
	 */
	private function __construct(
		private readonly string $bytes,
		private readonly array $xref,
	) {

	}//end __construct()

	/**
	 * Load PDF bytes with sapp, or false when they do not parse or the page
	 * tree reaches a node twice (a cycle, or a shared node, which the PDF
	 * specification does not allow either).
	 *
	 * @param string $bytes The PDF.
	 *
	 * @return PDFDoc|false The document, or false.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md#requirement-a-pdf-whose-page-tree-is-not-a-tree-must-be-refused-not-crash-the-request
	 */
	public static function load(string $bytes): PDFDoc|false {
		if (self::isTree(bytes: $bytes) === false) {
			return false;
		}

		return PDFDoc::from_string(buffer: $bytes);

	}//end load()

	/**
	 * Whether the page tree under the catalog's /Pages visits every node once.
	 * Bytes whose structure or root cannot be read count as a tree: sapp then
	 * fails on them by itself, without walking any pages.
	 *
	 * @param string $bytes The PDF.
	 *
	 * @return bool False when a node is reached twice.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md#requirement-a-pdf-whose-page-tree-is-not-a-tree-must-be-refused-not-crash-the-request
	 */
	public static function isTree(string $bytes): bool {
		$structure = @PDFUtilFnc::acquire_structure($bytes);
		if ($structure === false || $structure['trailer'] === false) {
			return true;
		}

		$guard = new self(bytes: $bytes, xref: $structure['xref']);
		$start = $guard->follow(value: $structure['trailer']['Root'], key: 'Pages');
		if ($start === null) {
			return true;
		}

		return $guard->visitsEachOnce(start: $start);

	}//end isTree()

	/**
	 * Walk the tree iteratively from a node, remembering every node visited.
	 *
	 * @param int $start The root /Pages node.
	 *
	 * @return bool False when a node is reached twice.
	 */
	private function visitsEachOnce(int $start): bool {
		$seen  = [];
		$stack = [$start];
		while ($stack !== []) {
			$oid = array_pop($stack);
			if (isset($seen[$oid]) === true) {
				return false;
			}

			$seen[$oid] = true;
			array_push($stack, ...array_reverse($this->kidsOf(oid: $oid)));
		}

		return true;

	}//end visitsEachOnce()

	/**
	 * The /Kids ids of a /Pages node; none for a page or anything unreadable.
	 *
	 * @param int $oid The node.
	 *
	 * @return list<int> The kid ids, in document order.
	 */
	private function kidsOf(int $oid): array {
		$object = $this->pagesNode(oid: $oid);
		if ($object === null || $object['Kids'] === false) {
			return [];
		}

		return self::ids(kids: $object['Kids']->get_object_referenced());

	}//end kidsOf()

	/**
	 * The object with this id when it is a /Pages node.
	 *
	 * @param int $oid The node.
	 *
	 * @return mixed The sapp object, or null.
	 */
	private function pagesNode(int $oid): mixed {
		$object = $this->find(oid: $oid);
		if ($object === false || $object['Type'] === false) {
			return null;
		}

		if ($object['Type']->val() !== 'Pages') {
			return null;
		}

		return $object;

	}//end pagesNode()

	/**
	 * Normalise sapp's referenced ids (one int, a list, or nothing) to a list.
	 *
	 * @param mixed $kids What get_object_referenced() returned.
	 *
	 * @return list<int> The ids.
	 */
	private static function ids(mixed $kids): array {
		if (is_int($kids) === true) {
			return [$kids];
		}

		if (is_array($kids) === false) {
			return [];
		}

		return array_values($kids);

	}//end ids()

	/**
	 * The object id a reference points at, then the id that key of that
	 * object points at.
	 *
	 * @param mixed  $value A reference value, or false.
	 * @param string $key   The key to follow inside the referenced object.
	 *
	 * @return int|null The id, or null when either step fails.
	 */
	private function follow(mixed $value, string $key): ?int {
		$oid = self::idOf(value: $value);
		if ($oid === null) {
			return null;
		}

		$object = $this->find(oid: $oid);
		if ($object === false || $object[$key] === false) {
			return null;
		}

		return self::idOf(value: $object[$key]);

	}//end follow()

	/**
	 * The sapp object with this id, or false. sapp takes the buffer and the
	 * xref by reference, so it gets copies, not the readonly properties.
	 *
	 * @param int $oid The object id.
	 *
	 * @return mixed The sapp object, or false.
	 */
	private function find(int $oid): mixed {
		$bytes = $this->bytes;
		$xref  = $this->xref;

		return @PDFUtilFnc::find_object($bytes, $xref, $oid);

	}//end find()

	/**
	 * The object id a reference value points at.
	 *
	 * @param mixed $value A reference value, or false.
	 *
	 * @return int|null The id, or null.
	 */
	private static function idOf(mixed $value): ?int {
		if ($value === false) {
			return null;
		}

		$oid = $value->get_object_referenced();
		if (is_int($oid) === false) {
			return null;
		}

		return $oid;

	}//end idOf()
}//end class

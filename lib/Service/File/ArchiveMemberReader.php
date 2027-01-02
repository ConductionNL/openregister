<?php

/**
 * ArchiveMemberReader: the bytes of the members an archive listing admitted
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCP\ITempManager;
use ZipArchive;

/**
 * Hands the bytes of each listed member of a zip, and of the zips nested in it, to a visitor.
 *
 * Reads only what ArchiveMemberEnumerator listed as LISTED: the listing has
 * already applied the bounds and refused the members that leave the archive
 * or are encrypted, so nothing here opens a member the enumerator would not.
 * A nested zip is handed over as a whole, so one that cannot be opened is
 * still scanned, and then copied to a temporary file and walked.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-each-archive-member-is-scanned-on-its-own-req-ums-002
 */
class ArchiveMemberReader {

	/**
	 * Constructor.
	 *
	 * @param ITempManager $temp Temporary files for a nested zip.
	 */
	public function __construct(
		private readonly ITempManager $temp,
	) {
	}//end __construct()

	/**
	 * A local copy of an archive, for its members to be listed and read.
	 *
	 * @param string $bytes The archive.
	 *
	 * @return string|null The path of the copy, or null when no copy could be made.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-each-archive-member-is-scanned-on-its-own-req-ums-002
	 */
	public function copyOf(string $bytes): ?string {
		$path = $this->temp->getTemporaryFile('.zip');
		if ($path === false || file_put_contents($path, $bytes) === false) {
			return null;
		}

		return $path;
	}//end copyOf()

	/**
	 * Visit every listed member with its bytes, nested archives and their members alike.
	 *
	 * @param string                         $path    The archive's local path.
	 * @param array<string, string>          $listed  Listed member path to MIME type.
	 * @param callable(string, string): void $visitor Called with the member path and its bytes.
	 *
	 * @return int The number of members visited.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-each-archive-member-is-scanned-on-its-own-req-ums-002
	 */
	public function each(string $path, array $listed, callable $visitor): int {
		$zip = new ZipArchive();
		if ($zip->open($path, ZipArchive::RDONLY) !== true) {
			return 0;
		}

		$visited = $this->walk(zip: $zip, visit: new ArchiveMemberVisit(listed: $listed, visitor: $visitor(...)));
		$zip->close();

		return $visited;
	}//end each()

	/**
	 * Visit the members of one open archive.
	 *
	 * @param ZipArchive         $zip   The open archive.
	 * @param ArchiveMemberVisit $visit The listing, the visitor and the archive's path prefix.
	 *
	 * @return int The number of members visited.
	 */
	private function walk(ZipArchive $zip, ArchiveMemberVisit $visit): int {
		$visited = 0;
		for ($index = 0; $index < $zip->numFiles; $index++) {
			$path = $visit->pathOf(name: (string)$zip->getNameIndex($index));
			if ($visit->admits(path: $path) === false) {
				continue;
			}

			$bytes = (string)$zip->getFromIndex($index);
			$visit->visit(path: $path, bytes: $bytes);
			$inside = $visit->isNestedZip(path: $path) === true ? $this->nested(bytes: $bytes, visit: $visit->inside(path: $path)) : 0;
			$visited += (1 + $inside);
		}

		return $visited;
	}//end walk()

	/**
	 * Visit the members of a nested zip, read through a temporary copy.
	 *
	 * @param string             $bytes The nested zip's bytes.
	 * @param ArchiveMemberVisit $visit The visit inside it.
	 *
	 * @return int The number of members visited.
	 */
	private function nested(string $bytes, ArchiveMemberVisit $visit): int {
		$copy = $this->temp->getTemporaryFile('.zip');
		if ($copy === false || file_put_contents($copy, $bytes) === false) {
			return 0;
		}

		$archive = new ZipArchive();
		if ($archive->open($copy, ZipArchive::RDONLY) !== true) {
			return 0;
		}

		$visited = $this->walk(zip: $archive, visit: $visit);
		$archive->close();

		return $visited;
	}//end nested()
}//end class

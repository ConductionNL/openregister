<?php

/**
 * ArchiveLevel
 *
 * One archive being walked: the open zip, where it sits inside the outer
 * archive, how deep it is, and the walk whose totals and listing it adds to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use ZipArchive;

/**
 * The archive a member is read from, during one enumeration.
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs
 */
final class ArchiveLevel {

	/**
	 * Constructor.
	 *
	 * @param ZipArchive  $zip    The open archive.
	 * @param ArchiveWalk $walk   The running totals and the listing.
	 * @param string      $prefix The path of the archive inside the outer one, with a trailing slash, or ''.
	 * @param int         $depth  1 for the outer archive.
	 */
	public function __construct(
		public readonly ZipArchive $zip,
		public readonly ArchiveWalk $walk,
		public readonly string $prefix='',
		public readonly int $depth=1,
	) {
	}//end __construct()

	/**
	 * The level of a zip nested in this one, listed under the member's path.
	 *
	 * @param ZipArchive $zip  The nested archive, open.
	 * @param string     $path The nested archive's listed path.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs
	 */
	public function inner(ZipArchive $zip, string $path): self {
		return new self(zip: $zip, walk: $this->walk, prefix: $path.'/', depth: $this->depth + 1);
	}//end inner()
}//end class

<?php

/**
 * ArchiveMemberVisit: the listing and the visitor of one pass over archive members, and where in the archive it is.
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

use Closure;

/**
 * The listed members (path to MIME type), the visitor, and the path prefix of the archive being walked.
 *
 * The outer archive has prefix ''; a nested zip listed as `a/b.zip` is walked with prefix `a/b.zip/`.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-each-archive-member-is-scanned-on-its-own-req-ums-002
 */
final readonly class ArchiveMemberVisit {

	/**
	 * Constructor.
	 *
	 * @param array<string, string>          $listed  Listed member path to MIME type.
	 * @param Closure(string, string): void  $visitor The visitor, called with a member's path and bytes.
	 * @param string                         $prefix  The walked archive's path in the outer one, with a trailing slash, or ''.
	 */
	public function __construct(
		public array $listed,
		public Closure $visitor,
		public string $prefix = '',
	) {
	}//end __construct()

	/**
	 * The walk of a nested archive listed at the given path.
	 *
	 * @param string $path The nested archive's listed path.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-each-archive-member-is-scanned-on-its-own-req-ums-002
	 */
	public function inside(string $path): self {
		return new self(listed: $this->listed, visitor: $this->visitor, prefix: $path . '/');
	}//end inside()

	/**
	 * The listed path of a member of the walked archive.
	 *
	 * @param string $name The member's name in the walked archive.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-each-archive-member-is-scanned-on-its-own-req-ums-002
	 */
	public function pathOf(string $name): string {
		return $this->prefix . $name;
	}//end pathOf()

	/**
	 * Whether the listing admitted the member at this path.
	 *
	 * @param string $path The member's listed path.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-each-archive-member-is-scanned-on-its-own-req-ums-002
	 */
	public function admits(string $path): bool {
		return array_key_exists($path, $this->listed);
	}//end admits()

	/**
	 * Whether the listing names the member at this path as a zip to walk into.
	 *
	 * @param string $path The member's listed path.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-each-archive-member-is-scanned-on-its-own-req-ums-002
	 */
	public function isNestedZip(string $path): bool {
		return ($this->listed[$path] ?? null) === 'application/zip';
	}//end isNestedZip()

	/**
	 * Hand a member to the visitor.
	 *
	 * @param string $path  The member's listed path.
	 * @param string $bytes The member's bytes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-each-archive-member-is-scanned-on-its-own-req-ums-002
	 */
	public function visit(string $path, string $bytes): void {
		($this->visitor)($path, $bytes);
	}//end visit()
}//end class

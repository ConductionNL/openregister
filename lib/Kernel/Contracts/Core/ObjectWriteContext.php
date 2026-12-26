<?php
/**
 * ObjectWriteContext: what a write validator is told about one object write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-the-validator-is-an-adapter-of-the-magic-engines-write-path-req-shv-017
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * One object write as a write validator sees it.
 *
 * Plain values only, so the kernel contract names no entity class: the
 * validator looks up the schema or register it needs through the contracts.
 */
final class ObjectWriteContext {

	/**
	 * Build the context of one write.
	 *
	 * @param array<string, mixed>      $object             The object as it will be stored.
	 * @param array<string, mixed>|null $stored             The stored version, or null on a create.
	 * @param int                       $schemaId           The schema the object is stored in.
	 * @param int                       $registerId         The register the object is stored in.
	 * @param boolean                    $draft              Whether the write saves a draft.
	 * @param array<int, string>        $excusedProperties  Properties this write is excused from checking.
	 * @param string|null               $principal          The uid of the user writing, or null for none.
	 */
	public function __construct(
		public readonly array $object,
		public readonly ?array $stored,
		public readonly int $schemaId,
		public readonly int $registerId,
		public readonly bool $draft=false,
		public readonly array $excusedProperties=[],
		public readonly ?string $principal=null,
	) {
	}//end __construct()

	/**
	 * Whether this write creates the object.
	 *
	 * @return boolean True when there is no stored version.
	 */
	public function isCreate(): bool {
		return $this->stored === null;
	}//end isCreate()
}//end class

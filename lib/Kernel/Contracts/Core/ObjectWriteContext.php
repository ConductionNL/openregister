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
	 * The object as it will be stored.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $object;

	/**
	 * The stored version, or null on a create.
	 *
	 * @var array<string, mixed>|null
	 */
	public readonly ?array $stored;

	/**
	 * The schema the object is stored in.
	 *
	 * @var int
	 */
	public readonly int $schemaId;

	/**
	 * The register the object is stored in.
	 *
	 * @var int
	 */
	public readonly int $registerId;

	/**
	 * Whether the write saves a draft.
	 *
	 * @var bool
	 */
	public readonly bool $draft;

	/**
	 * Properties this write is excused from checking.
	 *
	 * @var array<int, string>
	 */
	public readonly array $excusedProperties;

	/**
	 * The uid of the user writing, or null for none.
	 *
	 * @var string|null
	 */
	public readonly ?string $principal;

	/**
	 * Build the context of one write.
	 *
	 * The facts beside the object come as one array, so the port's value
	 * type stays small; each lands in its own typed property.
	 *
	 * @param array<string, mixed> $object The object as it will be stored.
	 * @param array                $facts  `schemaId` and `registerId` (required), and `stored` (null on a create),
	 *                                     `draft`, `excusedProperties` and `principal` (optional).
	 *
	 * @phpstan-param array{schemaId: int, registerId: int, stored?: array<string, mixed>|null, draft?: bool,
	 *     excusedProperties?: array<int, string>, principal?: string|null} $facts
	 * @psalm-param   array{schemaId: int, registerId: int, stored?: array<string, mixed>|null, draft?: bool,
	 *     excusedProperties?: array<int, string>, principal?: string|null} $facts
	 */
	public function __construct(array $object, array $facts) {
		$this->object            = $object;
		$this->stored            = ($facts['stored'] ?? null);
		$this->schemaId          = $facts['schemaId'];
		$this->registerId        = $facts['registerId'];
		$this->draft             = ($facts['draft'] ?? false);
		$this->excusedProperties = ($facts['excusedProperties'] ?? []);
		$this->principal         = ($facts['principal'] ?? null);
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

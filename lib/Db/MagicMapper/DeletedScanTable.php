<?php

/**
 * DeletedScanTable — one magic table of a trash scan, with the caller's access flags.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The register and schema of one magic table a trash scan reads, and whether the
 * schema's read rules and the organisation boundary apply to the caller.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class DeletedScanTable {

	/**
	 * Constructor.
	 *
	 * @param array{registerId: int, schemaId: int}  $table  The table's register and schema.
	 * @param array{rbac: bool, multitenancy: bool}  $access Whether to apply RBAC and the organisation boundary.
	 */
	public function __construct(
		public readonly array $table,
		public readonly array $access,
	) {
	}//end __construct()

	/**
	 * The table's name without the database prefix: `openregister_table_<register>_<schema>`.
	 *
	 * @return string
	 */
	public function bareName(): string {
		return 'openregister_table_' . $this->table['registerId'] . '_' . $this->table['schemaId'];
	}//end bareName()

	/**
	 * Whether the schema's read rules apply.
	 *
	 * @return bool
	 */
	public function rbac(): bool {
		return $this->access['rbac'];
	}//end rbac()

	/**
	 * Whether the organisation boundary applies.
	 *
	 * @return bool
	 */
	public function multitenancy(): bool {
		return $this->access['multitenancy'];
	}//end multitenancy()
}//end class

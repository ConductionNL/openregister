<?php

/**
 * BaseTableStep: one table of a whole-base import pass, in its rows pass or its links pass.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * The table {@see BaseImportRun} previews and commits next, within its pass.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
final readonly class BaseTableStep {
	/**
	 * Constructor.
	 *
	 * @param BaseImportPass $pass         The run so far.
	 * @param string         $table        The table.
	 * @param bool           $withDeferred Whether this is the links pass, writing links into tables written later.
	 * @param string         $path         The staged export, read for the attachments its archive holds.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function __construct(
		public BaseImportPass $pass,
		public string $table,
		public bool $withDeferred=false,
		public string $path='',
	) {
	}//end __construct()

	/**
	 * The source table, or null when the base has no table by that name.
	 *
	 * @return BaseTable|null
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function source(): ?BaseTable {
		return $this->pass->set->table(name: $this->table);
	}//end source()
}//end class

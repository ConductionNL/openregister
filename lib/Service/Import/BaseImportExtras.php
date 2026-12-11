<?php

/**
 * BaseImportExtras: what a base import carries over beside the rows.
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
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * Bundles the record views, attachments and history writers a base import runs after its rows land.
 *
 * Each may be null where a test builds the run without it; the run then skips that part.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
final class BaseImportExtras {

	/**
	 * Bundle the writers.
	 *
	 * @param BaseImportViews|null   $views   Saves the base's record views.
	 * @param BaseImportFiles|null   $files   Writes the base's attachments as files.
	 * @param BaseImportHistory|null $history Writes history tables onto the audit trail.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function __construct(
		public readonly ?BaseImportViews $views=null,
		public readonly ?BaseImportFiles $files=null,
		public readonly ?BaseImportHistory $history=null,
	) {
	}//end __construct()
}//end class

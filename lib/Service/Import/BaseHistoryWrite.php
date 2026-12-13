<?php

/**
 * BaseHistoryWrite: one history table of a base, where it links to, and who imports it from where.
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

use OCP\IUser;

/**
 * The history table {@see BaseImportHistory::write()} turns into audit entries on its parent records.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
final readonly class BaseHistoryWrite {
	/**
	 * Name the history table.
	 *
	 * @param BaseTable                             $table  The history table.
	 * @param array{parent: string, column: string} $entry  The parent table and the link column to it.
	 * @param string                                $source The product the base came from.
	 * @param IUser|null                            $actor  The importing user.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function __construct(
		public BaseTable $table,
		public array $entry,
		public string $source,
		public ?IUser $actor=null,
	) {
	}//end __construct()
}//end class

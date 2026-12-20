<?php

/**
 * OpenRegister archival domain: where a record category write loads and stores the record.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git_id>
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Kernel\Contracts\Core\MagicTableResaveInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;

/**
 * The two Core ports a record category write goes through: one loads the record, one stores it.
 *
 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
 */
final class RecordCategoryStores {
	/**
	 * Bundle the ports.
	 *
	 * @param ObjectReaderInterface     $reader Loads the record.
	 * @param MagicTableResaveInterface $store  Stores the record.
	 *
	 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
	 */
	public function __construct(
		public readonly ObjectReaderInterface $reader,
		public readonly MagicTableResaveInterface $store,
	) {
	}//end __construct()
}//end class

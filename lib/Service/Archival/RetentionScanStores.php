<?php

/**
 * The stores a retention row scan walks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCP\IDBConnection;

/**
 * The database and the repositories that name every table a retention decision can live in.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class RetentionScanStores {
	/**
	 * Bundle the services.
	 *
	 * @param IDBConnection          $db      Database connection for the row scans.
	 * @param RegisterSchemaCatalogInterface $catalog The register and schema repositories, used to enumerate pairs, and
	 *                                        the magic-table resolver.
	 * @param ObjectReaderInterface  $objects The row hydrator: loads a scanned magic-table row as its object.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function __construct(
		public readonly IDBConnection $db,
		public readonly RegisterSchemaCatalogInterface $catalog,
		public readonly ObjectReaderInterface $objects,
	) {
	}//end __construct()
}//end class

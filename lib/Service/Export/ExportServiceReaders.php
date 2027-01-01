<?php

/**
 * The readers ExportService reads registers, objects and display names with.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectNameCacheInterface;

/**
 * The register mapper, the object service and the name cache of an export.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ExportServiceReaders {

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface   $registerMapper The register mapper.
	 * @param ObjectOperationsInterface $objectService  The object service.
	 * @param ObjectNameCacheInterface  $cacheHandler   The cache handler for name resolution.
	 */
	public function __construct(
		public readonly RegisterMapperInterface $registerMapper,
		public readonly ObjectOperationsInterface $objectService,
		public readonly ObjectNameCacheInterface $cacheHandler,
	) {
	}//end __construct()
}//end class

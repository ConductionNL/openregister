<?php

/**
 * OpenRegister MappingMapperServices
 *
 * The cache a mapping mapper invalidates on writes and the logger it hands the tenancy port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;

/**
 * The cache a mapping mapper invalidates on writes and the logger it hands the tenancy port.
 */
final readonly class MappingMapperServices {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ICacheFactory   $cacheFactory Cache factory for the distributed mapping cache.
	 * @param LoggerInterface $logger       Logger, also handed to the tenancy port.
	 */
	public function __construct(
		public ICacheFactory $cacheFactory,
		public LoggerInterface $logger,
	) {
	}//end __construct()
}//end class

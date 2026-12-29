<?php

/**
 * ExternalRegisterLookupSource — how the external-register lookup reads and holds a record.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use OCA\OpenRegister\Service\ObjectSource\OpenConnectorHttpProvider;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\ICacheFactory;

/**
 * The collaborators {@see ExternalRegisterLookup} reads a record with: the
 * source, the state of the read, the cache and the clock.
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */
final class ExternalRegisterLookupSource {
	/**
	 * Names the state of the read. It holds no state of its own, so the bundle builds it itself.
	 *
	 * @var ExternalRegisterDegrade
	 */
	public readonly ExternalRegisterDegrade $degrade;

	/**
	 * Bundle the collaborators.
	 *
	 * @param OpenConnectorHttpProvider $http    Reads the record from the source.
	 * @param ICacheFactory             $caches  Holds an answer as long as its state allows.
	 * @param ITimeFactory              $time    When the record was fetched.
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	public function __construct(
		public readonly OpenConnectorHttpProvider $http,
		public readonly ICacheFactory $caches,
		public readonly ITimeFactory $time,
	) {
		$this->degrade = new ExternalRegisterDegrade();
	}//end __construct()
}//end class

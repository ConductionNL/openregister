<?php

/**
 * What SourceService checks a source write against: the fetcher per type, the users, decision tables and JSON Schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sync;

use OCA\OpenRegister\Service\Dmn\DecisionTableValidatorInterface;
use OCA\OpenRegister\Service\Oas\OasRequestValidatorInterface;
use OCP\IUserManager;

/**
 * The validators of a source write, bundled so SourceService takes them as one.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
final class SourceValidators {

	/**
	 * Constructor.
	 *
	 * @param SourceFetcherLookupInterface    $fetchers The fetcher per type, with its config schema.
	 * @param IUserManager                    $users    Resolves `runAs`.
	 * @param DecisionTableValidatorInterface $tables   Checks `conflictRules`.
	 * @param OasRequestValidatorInterface    $schemas  Checks `config` against the fetcher's JSON Schema.
	 */
	public function __construct(
		public readonly SourceFetcherLookupInterface $fetchers,
		public readonly IUserManager $users,
		public readonly DecisionTableValidatorInterface $tables,
		public readonly OasRequestValidatorInterface $schemas,
	) {
	}//end __construct()
}//end class

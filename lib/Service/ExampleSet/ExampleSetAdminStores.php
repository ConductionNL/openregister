<?php

/**
 * OpenRegister Example Set Admin Stores
 *
 * The catalogue, record, installer and remover of the admin service, bundled so its constructor stays short.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallerInterface;

/**
 * The catalogue, record, installer and remover of the admin service, bundled so its constructor stays short.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
final class ExampleSetAdminStores {
	/**
	 * Constructor.
	 *
	 * @param ExampleSetCatalogueInterface $catalogue Lists the sets and gathers a plan.
	 * @param ExampleSetRecordInterface    $record    Says whether a set is loaded.
	 * @param ExampleSetInstallerInterface $installer Checks and installs a plan.
	 * @param ExampleSetRemoverInterface   $remover   Removes a set.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ExampleSetCatalogueInterface $catalogue,
		public readonly ExampleSetRecordInterface $record,
		public readonly ExampleSetInstallerInterface $installer,
		public readonly ExampleSetRemoverInterface $remover,
	) {
	}//end __construct()
}//end class

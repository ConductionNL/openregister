<?php

/**
 * The catalogue and the installer occ openregister:example-set:install works with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-install-proves-what-arrived-req-exs-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallerInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogueInterface;

/**
 * The catalogue and the installer occ openregister:example-set:install works with.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-install-proves-what-arrived-req-exs-006
 */
final class ExampleSetInstallServices {
	/**
	 * Bundle the services.
	 *
	 * @param ExampleSetCatalogueInterface $catalogue Gathers the set.
	 * @param ExampleSetInstallerInterface $installer Checks, writes and proves.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-install-proves-what-arrived-req-exs-006
	 */
	public function __construct(
		public readonly ExampleSetCatalogueInterface $catalogue,
		public readonly ExampleSetInstallerInterface $installer,
	) {
	}//end __construct()
}//end class

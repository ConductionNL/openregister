<?php

/**
 * OpenRegister object export caller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCP\IUserSession;

/**
 * The caller of the object export API and the exporter that writes their rows.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/configuration.md
 */
final class ObjectExportCaller {
	/**
	 * Bundle the services.
	 *
	 * @param IUserSession            $userSession   Resolves the caller; none means the public path.
	 * @param ObjectExporterInterface $exportService Writes the rows in each format.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/configuration.md
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly ObjectExporterInterface $exportService,
	) {
	}//end __construct()
}//end class

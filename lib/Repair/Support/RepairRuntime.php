<?php

/**
 * OpenRegister repair runtime
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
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

namespace OCA\OpenRegister\Repair\Support;

use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * The app config that holds a repair step's done marker, and the logger the step reports with.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final readonly class RepairRuntime {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IAppConfig      $config Holds the done marker.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		public IAppConfig $config,
		public LoggerInterface $logger,
	) {
	}//end __construct()
}//end class

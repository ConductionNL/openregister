<?php

/**
 * OpenRegister tmlo guards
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

use OCA\OpenRegister\Kernel\Contracts\Core\ExportGuardInterface;
use Psr\Log\LoggerInterface;

/**
 * Services of the tmlo API.
 *
 * @spec openspec/specs/tmlo-metadata/spec.md
 */
final class TmloGuards {
	/**
	 * Bundle the services.
	 *
	 * @param ExportGuardInterface      $exportGate The export verb, checked before any archival metadata leaves.
	 * @param LoggerInterface $logger     Logger interface
	 *
	 * @spec openspec/specs/tmlo-metadata/spec.md
	 */
	public function __construct(
		public readonly ExportGuardInterface $exportGate,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class

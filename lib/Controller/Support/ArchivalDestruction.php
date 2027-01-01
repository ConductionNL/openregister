<?php

/**
 * OpenRegister archival destruction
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

use OCA\OpenRegister\Service\Archival\DestructionServiceInterface;
use OCA\OpenRegister\Service\Archival\LegalHoldServiceInterface;

/**
 * The destruction of records and the legal holds that stop it.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalDestruction {
	/**
	 * Bundle the services.
	 *
	 * @param DestructionServiceInterface $destructionService Destruction service.
	 * @param LegalHoldServiceInterface   $legalHoldService   Legal hold service.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function __construct(
		public readonly DestructionServiceInterface $destructionService,
		public readonly LegalHoldServiceInterface $legalHoldService,
	) {
	}//end __construct()
}//end class

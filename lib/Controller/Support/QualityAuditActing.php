<?php

/**
 * OpenRegister quality audit acting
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

/**
 * The administrator check and the actions done as the acting user.
 *
 * @spec openspec/specs/data-quality-scoring/spec.md
 */
final class QualityAuditActing {
	/**
	 * Bundle the services.
	 *
	 * @param AdministratorOnlyGate $gate    The administrator check.
	 * @param QualityAuditActions   $actions The actions done as the acting user.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md
	 */
	public function __construct(
		public readonly AdministratorOnlyGate $gate,
		public readonly QualityAuditActions $actions,
	) {
	}//end __construct()
}//end class

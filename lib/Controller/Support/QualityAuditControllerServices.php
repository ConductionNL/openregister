<?php

/**
 * OpenRegister quality audit controller services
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

use OCA\OpenRegister\Service\Quality\QualityAuditServiceInterface;
use OCA\OpenRegister\Service\Quality\QualityAuditStores;

/**
 * The services of the quality audit API.
 *
 * @spec openspec/specs/data-quality-scoring/spec.md
 */
final class QualityAuditControllerServices {

	/**
	 * The audits.
	 *
	 * @var QualityAuditServiceInterface
	 */
	public readonly QualityAuditServiceInterface $service;

	/**
	 * The audit and run lookups.
	 *
	 * @var QualityAuditStores
	 */
	public readonly QualityAuditStores $stores;

	/**
	 * The administrator check.
	 *
	 * @var AdministratorOnlyGate
	 */
	public readonly AdministratorOnlyGate $gate;

	/**
	 * The actions done as the acting user.
	 *
	 * @var QualityAuditActions
	 */
	public readonly QualityAuditActions $actions;

	/**
	 * Bundle the services.
	 *
	 * @param QualityAuditReads  $audits The audits and their lookups.
	 * @param QualityAuditActing $acting The administrator check and the actions.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md
	 */
	public function __construct(QualityAuditReads $audits, QualityAuditActing $acting) {
		$this->service = $audits->service;
		$this->stores  = $audits->stores;
		$this->gate    = $acting->gate;
		$this->actions = $acting->actions;
	}//end __construct()
}//end class

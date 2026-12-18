<?php

/**
 * CasePlanServiceInterface: what callers outside the Service component ask of CasePlanService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Case;

/**
 * Case plans, as the case controller and the case listeners use them: the union of the four
 * role interfaces. Callers that need one role can depend on that role alone.
 */
interface CasePlanServiceInterface extends
	CasePlanReaderInterface,
	CasePlanLifecycleInterface,
	CasePlanItemActionsInterface,
	CasePlanEventsInterface {
}//end interface

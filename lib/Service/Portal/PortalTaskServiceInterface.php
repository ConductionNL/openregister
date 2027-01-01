<?php

/**
 * PortalTaskServiceInterface: a subject's portal tasks, listed, shown and completed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Portal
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

namespace OCA\OpenRegister\Service\Portal;

/**
 * What the portal task controller needs of PortalTaskService.
 * Bound to PortalTaskService in ContractBindings, so it resolves to the same shared instance.
 *
 * It is the union of PortalTaskReaderInterface (list, show and render a subject's tasks) and
 * PortalTaskCompletionInterface (complete a task); the default outcome stays here.
 */
interface PortalTaskServiceInterface extends PortalTaskReaderInterface, PortalTaskCompletionInterface {
	/**
	 * The outcome a portal completion records when the party names none.
	 *
	 * @var string
	 */
	public const DEFAULT_OUTCOME = 'submitted';
}//end interface

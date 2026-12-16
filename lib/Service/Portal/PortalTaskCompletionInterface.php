<?php

/**
 * PortalTaskCompletionInterface: Completes a task on behalf of a portal subject.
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

use OCA\OpenRegister\Db\Task;

/**
 * Completes a task on behalf of a portal subject.
 *
 * One role of PortalTaskServiceInterface: a caller that needs only this role types against it.
 */
interface PortalTaskCompletionInterface {
	/**
	 * Complete a portal task as the acting subject, storing its uploads on the case object first.
	 *
	 * @param PortalSubject                    $subject The acting subject.
	 * @param string                           $uuid    The task uuid.
	 * @param PortalCompletion $completion What the party submitted: answers, comment, uploads and outcome.
	 * @param string                           $viaApp  The app completing the task in-process, or empty.
	 *
	 * @return Task The completed task.
	 */
	public function complete(
		PortalSubject $subject,
		string $uuid,
		PortalCompletion $completion=new PortalCompletion(),
		string $viaApp = '',
	): Task;
}//end interface

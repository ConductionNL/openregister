<?php

/**
 * The notifications the operations console lists.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\NotificationTemplatesInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationStatisticsInterface;

/**
 * The notification dispatch history, the queue and the shipped templates the operations console reads.
 *
 * @spec openspec/specs/operations-console/spec.md
 */
final class OperationsConsoleNotifications {
	/**
	 * Bundle the collaborators.
	 *
	 * @param NotificationStatisticsInterface $statistics The dispatches per status and the queue size.
	 * @param NotificationTemplatesInterface  $templates  The shipped notification texts.
	 *
	 * @spec openspec/specs/operations-console/spec.md
	 */
	public function __construct(
		public readonly NotificationStatisticsInterface $statistics,
		public readonly NotificationTemplatesInterface $templates,
	) {
	}//end __construct()
}//end class

<?php

/**
 * OpenRegister task lists store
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

use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCA\OpenRegister\Service\Task\VtodoCalendarLocator;

/**
 * The object task store and the locator of the session user's task list.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class TaskListsStore {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectCalendarTasksInterface $tasks   The object task store.
	 * @param VtodoCalendarLocator|null    $locator Finds or makes the session user's task list.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function __construct(
		public readonly ObjectCalendarTasksInterface $tasks,
		public readonly ?VtodoCalendarLocator $locator = null,
	) {
	}//end __construct()
}//end class

<?php

/**
 * The services that fill an inbox row beyond the task and its subject object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\PortalTaskDeliveryMapper;

/**
 * The services that fill an inbox row beyond the task and its subject object: the delivery
 * state of an external ask, the located subject and the derived flags. Every service is
 * optional: absent, the row says so instead of the task list failing over a lookup.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
final class TaskInboxRowServices {

	/**
	 * Constructor.
	 *
	 * @param ?PortalTaskDeliveryMapper $deliveries Reads the delivery state of an EXTERNAL task's
	 *                                              ask; absent, the row says so.
	 * @param ?TaskSubjectLocator       $locator    Reads located subjects from their own tables;
	 *                                              absent, every subject is resolved by the
	 *                                              cross-table search.
	 * @param ?TaskInboxRowFlags        $flags      The services behind the derived flags; absent,
	 *                                              no row is blocked, `can` is empty and no absence shows.
	 */
	public function __construct(
		public readonly ?PortalTaskDeliveryMapper $deliveries = null,
		public readonly ?TaskSubjectLocator $locator = null,
		public readonly ?TaskInboxRowFlags $flags = null,
	) {
	}//end __construct()
}//end class

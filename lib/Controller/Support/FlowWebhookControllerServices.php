<?php

/**
 * The collaborators of the flow webhook endpoint, in one bundle.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

/**
 * Bundles the call readers, the delivery-id stores, the trigger lookup and the run starters.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
final class FlowWebhookControllerServices {

	/**
	 * Decides whether a call may start a run.
	 *
	 * @var FlowWebhookAdmission
	 */
	public readonly FlowWebhookAdmission $admission;

	/**
	 * Queues the run of an admitted call and answers the caller.
	 *
	 * @var FlowWebhookQueueing
	 */
	public readonly FlowWebhookQueueing $queueing;

	/**
	 * Constructor.
	 *
	 * @param FlowWebhookCallReaders    $call       Reads the call's raw body, bounded, and its headers and query.
	 * @param FlowWebhookDeliveryStores $deliveries Remembers delivery ids: the distributed cache, else the durable store.
	 * @param FlowWebhookTargets        $targets    Finds the trigger, its secret and the addressed flow.
	 * @param FlowWebhookRunning        $running    Queues or runs the flow, and logs a refused run.
	 */
	public function __construct(
		public readonly FlowWebhookCallReaders $call,
		public readonly FlowWebhookDeliveryStores $deliveries,
		public readonly FlowWebhookTargets $targets,
		public readonly FlowWebhookRunning $running,
	) {
		$this->admission = new FlowWebhookAdmission(targets: $targets, call: $call);
		$this->queueing  = new FlowWebhookQueueing(
			deliveries: $deliveries,
			running: $running,
			call: $call,
			answers: new FlowWebhookAnswers(running: $running)
		);
	}//end __construct()
}//end class

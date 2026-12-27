<?php

/**
 * How the flow webhook endpoint starts, and when asked answers, a run.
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

use OCA\OpenRegister\Service\Flow\FlowRunAdvancerInterface;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use Psr\Log\LoggerInterface;

/**
 * Bundles the run queue, the inline advancer and the logger of refused runs.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
final class FlowWebhookRunning {

	/**
	 * Constructor.
	 *
	 * @param FlowRunServiceInterface       $runs     The run queue.
	 * @param LoggerInterface               $logger   Logs a refused run.
	 * @param FlowRunAdvancerInterface|null $advancer Runs a call inline when its trigger declares a response.
	 */
	public function __construct(
		public readonly FlowRunServiceInterface $runs,
		public readonly LoggerInterface $logger,
		public readonly ?FlowRunAdvancerInterface $advancer=null,
	) {
	}//end __construct()
}//end class

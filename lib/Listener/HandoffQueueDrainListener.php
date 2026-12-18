<?php

/**
 * OpenRegister Handoff Queue Drain Listener
 *
 * Event-driven drain triggers for `whenUnavailable: queue` handoffs
 * (ADR-051): when a schema is saved (its implemented types — including
 * `allOf` ancestors, via the resolver — may now cover a parked kind) or an
 * app is (re-)enabled (its lingering schemas become resolvable again), sweep
 * the parked queue and execute every entry whose kind now resolves. The
 * fallback {@see \OCA\OpenRegister\BackgroundJob\HandoffQueueDrainJob} catches paths
 * that bypass these events (e.g. register import).
 *
 * The sweep is cheap when nothing is parked (one indexed SELECT), so running
 * it synchronously on schema-save is acceptable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffQueueDrainListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ParkedHandoffDrainInterface;
use OCP\App\Events\AppEnableEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Drain parked queue-mode handoffs when a provider may have appeared.
 *
 * @template-implements IEventListener<SchemaCreatedEvent|SchemaUpdatedEvent|AppEnableEvent>
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 *   (Scenario: No provider installed, queue mode)
 */
class HandoffQueueDrainListener implements IEventListener, HandoffQueueDrainListenerInterface {
	/**
	 * Constructor.
	 *
	 * @param ParkedHandoffDrainInterface $handoffService The handoff engine (drain surface).
	 * @param LoggerInterface $logger Structured logging.
	 */
	public function __construct(
		private readonly ParkedHandoffDrainInterface $handoffService,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Handle a schema-save or app-enable event by sweeping the parked queue.
	 *
	 * Every parked entry whose kind now resolves (the drain re-checks through
	 * `SemanticTypeResolver`, which covers `allOf`-ancestor inheritance) is
	 * executed as its original requester; unresolvable kinds stay parked.
	 * Never lets a drain failure break the triggering save/enable.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: No provider installed, queue mode)
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($this->isDrainTrigger(event: $event) === false) {
			return;
		}

		try {
			$this->drain(event: $event);
		} catch (\Throwable $e) {
			// The triggering save/enable must never fail because of a drain error.
			$this->logger->warning(
				message: '[HandoffQueueDrainListener] Drain sweep failed: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'event' => get_class($event)]
			);
		}
	}//end handle()

	/**
	 * Whether the event may have made a provider appear: a schema save or an app enable.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return bool
	 */
	private function isDrainTrigger(Event $event): bool {
		return $event instanceof SchemaCreatedEvent
			|| $event instanceof SchemaUpdatedEvent
			|| $event instanceof AppEnableEvent;

	}//end isDrainTrigger()

	/**
	 * Sweep the parked queue, logging the summary when anything was drained or failed.
	 *
	 * @param Event $event The triggering event.
	 *
	 * @return void
	 */
	private function drain(Event $event): void {
		$summary = $this->handoffService->drainParked();
		if ($summary['drained'] > 0 || $summary['failed'] > 0) {
			$this->logger->info(
				message: '[HandoffQueueDrainListener] Drained parked handoffs after ' . get_class($event),
				context: ['file' => __FILE__, 'line' => __LINE__, 'summary' => $summary]
			);
		}

	}//end drain()
}//end class

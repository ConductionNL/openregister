<?php

/**
 * OpenRegister ObjectEventTrace
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Event\ObjectEventSubscription;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * The overhead trace of one request's {@see ObjectEventProxyListener} dispatches.
 *
 * Armed by the same flag file as the write-path probe; a single
 * `file_exists` per process when off. The listener owns one instance.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
class ObjectEventTrace {

	/**
	 * Layout of one trace log line.
	 *
	 * @var string
	 */
	private const TRACE_FORMAT = "%s proxy subscriptions=%d dispatches=%d invoked=%d skipped=%d"
		. " proxyUs=%.1f mapUs=%.1f steadyPerDispatchUs=%.1f listenerUs=%.1f\n";

	/**
	 * Whether the overhead trace is armed; null until resolved once per request.
	 *
	 * @var boolean|null
	 */
	private ?bool $traceOn = null;

	/**
	 * Whether the trace flush has been registered for this request.
	 *
	 * @var boolean
	 */
	private bool $traceArmed = false;

	/**
	 * Trace counters: dispatches, invoked, skipped, proxy microseconds,
	 * listener microseconds.
	 *
	 * @var array<string, float>
	 */
	private array $trace = [
		'dispatch' => 0.0,
		'invoked' => 0.0,
		'skipped' => 0.0,
		'proxyUs' => 0.0,
		'listenerUs' => 0.0,
		'mapUs' => 0.0,
	];

	/**
	 * Start the trace of one dispatch.
	 *
	 * @return float hrtime at the start of the dispatch, or 0 when not tracing.
	 */
	public function dispatch(): float {
		if ($this->enable() === false) {
			return 0.0;
		}

		$this->trace['dispatch'] += 1.0;
		return (float)hrtime(true);
	}//end dispatch()

	/**
	 * Whether the trace is on, as resolved by the first dispatch.
	 *
	 * @return boolean
	 */
	public function isOn(): bool {
		return $this->traceOn === true;
	}//end isOn()

	/**
	 * Count one skipped subscription while tracing.
	 *
	 * @return void
	 */
	public function skipped(): void {
		if ($this->traceOn === true) {
			$this->trace['skipped'] += 1.0;
		}
	}//end skipped()

	/**
	 * Add one dispatch's proxy and listener time to the trace.
	 *
	 * @param float $start      hrtime at the start of the dispatch.
	 * @param float $listenerNs Nanoseconds spent inside listeners.
	 *
	 * @return void
	 */
	public function totals(float $start, float $listenerNs): void {
		if ($this->traceOn !== true) {
			return;
		}

		$total = ((float)hrtime(true) - $start);
		$this->trace['proxyUs'] += (($total - $listenerNs) / 1000.0);
		$this->trace['listenerUs'] += ($listenerNs / 1000.0);
	}//end totals()

	/**
	 * Add the time one slug-map resolution took.
	 *
	 * @param float $start hrtime at the start of the resolution.
	 *
	 * @return void
	 */
	public function mapTime(float $start): void {
		$this->trace['mapUs'] += (((float)hrtime(true) - $start) / 1000.0);
	}//end mapTime()

	/**
	 * Run one listener while tracing and count it.
	 *
	 * @param IEventListener<Event> $listener The listener.
	 * @param Event                 $event    The dispatched event.
	 *
	 * @return float Nanoseconds spent inside the listener.
	 */
	public function timedHandle(IEventListener $listener, Event $event): float {
		$this->trace['invoked'] += 1.0;
		$handlerStart = (float)hrtime(true);
		$listener->handle($event);
		return ((float)hrtime(true) - $handlerStart);
	}//end timedHandle()

	/**
	 * Resolve the flag once and register the flush when armed.
	 *
	 * Shares the write-path probe's flag file so one `touch` arms both.
	 *
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) A diagnostics flag; a path outside open_basedir reads as off without a warning.
	 *
	 * @return boolean
	 */
	private function enable(): bool {
		if ($this->traceOn === null) {
			$this->traceOn = @file_exists('/tmp/or-trace-write-phases');
		}

		if ($this->traceOn === true && $this->traceArmed === false) {
			$this->traceArmed = true;
			register_shutdown_function(
				function (): void {
					$this->flush();
				}
			);
		}

		return $this->traceOn;
	}//end enable()

	/**
	 * Append this request's proxy overhead to the trace log.
	 *
	 * `proxyUs` is the proxy's OWN cost: total time inside handle() minus the
	 * time spent inside the listener handlers it invoked. That is the number
	 * the mechanism has to beat, since a filter that costs more than the
	 * handlers it skips is a net loss.
	 *
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) A best-effort diagnostics write; a failed write must not break the request.
	 *
	 * @return void
	 */
	private function flush(): void {
		if ($this->trace['dispatch'] <= 0.0) {
			return;
		}

		@file_put_contents('/tmp/or-event-proxy.log', $this->line(), (FILE_APPEND | LOCK_EX));
	}//end flush()

	/**
	 * This request's trace counters as one log line.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectEventSubscription is the request-wide subscription table every listener shares by design.
	 */
	private function line(): string {
		$trace = $this->trace;
		return sprintf(
			self::TRACE_FORMAT,
			date('H:i:s'),
			ObjectEventSubscription::subscriptionCount(),
			(int)$trace['dispatch'],
			(int)$trace['invoked'],
			(int)$trace['skipped'],
			$trace['proxyUs'],
			$trace['mapUs'],
			(($trace['proxyUs'] - $trace['mapUs']) / $trace['dispatch']),
			$trace['listenerUs']
		);
	}//end line()
}//end class

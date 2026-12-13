<?php

/**
 * GraphQL Subscription Controller (SSE)
 *
 * Provides a Server-Sent Events endpoint for GraphQL subscriptions.
 * Clients connect via GET and receive real-time object change events.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */

namespace OCA\OpenRegister\Notifications\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Notifications\Service\GraphQL\EventStreamFilter;
use OCA\OpenRegister\Notifications\Service\GraphQL\SubscriptionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * SSE endpoint for GraphQL subscriptions.
 *
 * Supports:
 * - Schema filtering via ?schema={id}
 * - Register filtering via ?register={id}
 * - Reconnection via Last-Event-ID header
 *
 * @psalm-suppress UnusedClass - Registered via routes.php
 *
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 */
class GraphQLSubscriptionController extends Controller {

	/**
	 * How long one request streams before the client has to reconnect, in seconds.
	 *
	 * @var int
	 */
	private const MAX_STREAM_SECONDS = 30;

	/**
	 * Seconds between two polls of the event buffer.
	 *
	 * @var int
	 */
	private const POLL_INTERVAL_SECONDS = 1;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Request object
	 * @param SubscriptionService $subscriptionService Subscription service
	 */
	public function __construct(
		IRequest $request,
		private readonly SubscriptionService $subscriptionService,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * SSE subscription endpoint.
	 *
	 * Streams object change events (create, update, delete) in real-time.
	 * Filters by schema and register when specified.
	 * Supports reconnection via Last-Event-ID header.
	 *
	 * @return Response SSE stream response
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Guarded downstream: SubscriptionService filters every streamed event through
	 *   verifyEventRBAC -> PermissionHandlerInterface::hasPermission(schema,'read'); non-readable schemas are never streamed.
	 *
	 * @CORS
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function subscribe(): Response {
		$filter = $this->requestedFilter();
		$this->openEventStream();

		// Send initial events (replay from buffer since lastEventId).
		$events = $this->subscriptionService->eventsMatching(filter: $filter);
		$lastEventId = $this->streamEvents(events: $events, lastEventId: $filter->lastEventId);
		$this->sendHeartbeat();

		$this->pollForEvents(filter: $filter, lastEventId: $lastEventId);

		// Return empty response (output already sent via echo).
		return new Response();
	}//end subscribe()

	/**
	 * The stream filter the request asks for: schema, register and the reconnection id.
	 *
	 * @return EventStreamFilter The filter; absent parameters stay null.
	 */
	private function requestedFilter(): EventStreamFilter {
		$lastId = $this->request->getHeader('Last-Event-ID');
		if (empty($lastId) === true) {
			$lastId = null;
		}

		return new EventStreamFilter(
			lastEventId: $lastId,
			schemaId: self::optionalInt(value: $this->request->getParam('schema')),
			registerId: self::optionalInt(value: $this->request->getParam('register'))
		);
	}//end requestedFilter()

	/**
	 * A query parameter as an integer, or null when it is absent.
	 *
	 * @param mixed $value The parameter value.
	 *
	 * @return int|null The integer, or null.
	 */
	private static function optionalInt(mixed $value): ?int {
		if ($value === null) {
			return null;
		}

		return (int)$value;
	}//end optionalInt()

	/**
	 * Send the SSE headers and end one level of output buffering, so frames reach the client at once.
	 *
	 * @return void
	 */
	private function openEventStream(): void {
		header('Content-Type: text/event-stream');
		header('Cache-Control: no-cache');
		header('Connection: keep-alive');
		header('X-Accel-Buffering: no');

		if (ob_get_level() > 0) {
			ob_end_flush();
		}
	}//end openEventStream()

	/**
	 * Poll for new events until the time budget runs out or the client disconnects.
	 *
	 * The budget is 30 seconds, to stay inside the PHP time limit; a heartbeat
	 * follows every poll.
	 *
	 * @param EventStreamFilter $filter      The schema and register filter.
	 * @param string|null       $lastEventId The id of the last event sent, or null.
	 *
	 * @return void
	 */
	private function pollForEvents(EventStreamFilter $filter, ?string $lastEventId): void {
		$startTime = time();
		while ((time() - $startTime) < self::MAX_STREAM_SECONDS) {
			sleep(self::POLL_INTERVAL_SECONDS);

			$newEvents = $this->subscriptionService->eventsMatching(
				filter: new EventStreamFilter(lastEventId: $lastEventId, schemaId: $filter->schemaId, registerId: $filter->registerId)
			);
			$lastEventId = $this->streamEvents(events: $newEvents, lastEventId: $lastEventId);
			$this->sendHeartbeat();

			if (connection_aborted() === 1) {
				break;
			}
		}
	}//end pollForEvents()

	/**
	 * Echo events as SSE frames.
	 *
	 * @param array<int, array<string, mixed>> $events      The events, oldest first.
	 * @param string|null                      $lastEventId The id of the last event sent before these.
	 *
	 * @return string|null The id of the last event sent, unchanged when there were none.
	 */
	private function streamEvents(array $events, ?string $lastEventId): ?string {
		foreach ($events as $event) {
			echo $this->subscriptionService->formatAsSSE($event);
			$lastEventId = $event['id'];
		}

		return $lastEventId;
	}//end streamEvents()

	/**
	 * Echo a heartbeat comment and flush, which keeps the connection alive.
	 *
	 * @return void
	 */
	private function sendHeartbeat(): void {
		echo ": heartbeat\n\n";
		flush();
	}//end sendHeartbeat()
}//end class

<?php

/**
 * Queues one run for an admitted webhook call and remembers its delivery id.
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

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowWebhookRequest;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * Starts the run, answers a repeated delivery with the first run's id, and answers the caller.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
final class FlowWebhookQueueing {

	/**
	 * How long a delivery id is remembered, in seconds.
	 *
	 * @var integer
	 */
	public const DELIVERY_TTL = 86400;

	/**
	 * The scope delivery ids are remembered under in the durable store.
	 *
	 * @var string
	 */
	public const DELIVERY_SCOPE = 'flow-webhook-delivery';

	/**
	 * The run trigger name of a webhook-fired run.
	 *
	 * @var string
	 */
	public const TRIGGER = 'webhook';

	/**
	 * Constructor.
	 *
	 * @param FlowWebhookDeliveryStores $deliveries The delivery-id stores.
	 * @param FlowWebhookRunning        $running    The run queue and the logger.
	 * @param FlowWebhookCallReaders    $call       The call readers.
	 * @param FlowWebhookAnswers        $answers    Answers the caller.
	 */
	public function __construct(
		private readonly FlowWebhookDeliveryStores $deliveries,
		private readonly FlowWebhookRunning $running,
		private readonly FlowWebhookCallReaders $call,
		private readonly FlowWebhookAnswers $answers,
	) {
	}//end __construct()

	/**
	 * Queue the run of an admitted call and answer the caller.
	 *
	 * @param array           $target   The admitted trigger and node.
	 * @param FlowWebhookCall $received The address token, the path after it, the parsed body and the headers.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	public function accept(array $target, FlowWebhookCall $received): JSONResponse {
		$config = (array)($target['node']['config'] ?? []);
		$queued = $this->queue(
			trigger: $target['trigger'],
			call: ['token' => $received->token, 'payload' => $received->input] + $this->boundCall(received: $received, config: $config)
		);
		if (($queued instanceof FlowRun) === false) {
			return $queued;
		}

		return $this->answers->respond(config: $config, run: $queued);
	}//end accept()

	/**
	 * The bound request and the delivery id of a received call.
	 *
	 * @param FlowWebhookCall $received The address token, the path after it, the parsed body and the headers.
	 * @param array           $config   The webhook node's config, which names the delivery id header.
	 *
	 * @return array{request: array<string, mixed>, delivery: string} The bound request and the delivery id.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 */
	private function boundCall(FlowWebhookCall $received, array $config): array {
		return [
			'request' => FlowWebhookRequest::bind(parts: $this->call->incoming(), path: $received->path, body: $received->input),
			'delivery' => $received->deliveryId(config: $config),
		];
	}//end boundCall()

	/**
	 * Queue the run unless this delivery id was seen.
	 *
	 * @param array                                                                 $trigger The stored trigger.
	 * @param array{token: string, payload: mixed, request: mixed, delivery: string} $call    The address token, the parsed body,
	 *                                                                                        the bound request and the delivery id.
	 *
	 * @return JSONResponse|FlowRun The 202 of a repeat, the 404 of a refused run, or the queued run.
	 */
	private function queue(array $trigger, array $call): JSONResponse|FlowRun {
		['token' => $token, 'delivery' => $delivery] = $call;
		$repeat   = $this->repeatOf(token: $token, delivery: $delivery);
		if ($repeat !== null) {
			return $repeat;
		}

		$run = $this->startRun(flowId: $trigger['flow'], context: self::runContext(trigger: $trigger, call: $call));
		if ($run === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		$this->rememberRun(delivery: ['token' => $token, 'id' => $delivery], run: $run);
		return $run;
	}//end queue()

	/**
	 * Remember the run a delivery id started, so a repeat answers 202 with it; a call without one is not remembered.
	 *
	 * @param array{token: string, id: string} $delivery The address token and the delivery id, '' when the call carries none.
	 * @param FlowRun                          $run      The queued run.
	 *
	 * @return void
	 */
	private function rememberRun(array $delivery, FlowRun $run): void {
		if ($delivery['id'] === '') {
			return;
		}

		$key = ['token' => $delivery['token'], 'key' => self::deliveryKey(token: $delivery['token'], delivery: $delivery['id'])];
		$this->rememberDelivery(delivery: $key, runId: (string)$run->getUuid());
	}//end rememberRun()

	/**
	 * The 202 of a delivery id already seen at this address, or null.
	 *
	 * @param string $token    The address token.
	 * @param string $delivery The delivery id, '' when the call carries none.
	 *
	 * @return JSONResponse|null
	 */
	private function repeatOf(string $token, string $delivery): ?JSONResponse {
		if ($delivery === '') {
			return null;
		}

		$seen = $this->seenDelivery(token: $token, deliveryKey: self::deliveryKey(token: $token, delivery: $delivery));
		if ($seen === null) {
			return null;
		}

		return new JSONResponse(['runId' => $seen], Http::STATUS_ACCEPTED);
	}//end repeatOf()

	/**
	 * The key a delivery is remembered under: its id, scoped to the address.
	 *
	 * @param string $token    The address token.
	 * @param string $delivery The delivery id.
	 *
	 * @return string
	 */
	private static function deliveryKey(string $token, string $delivery): string {
		return md5($token . '|' . $delivery);
	}//end deliveryKey()

	/**
	 * The context of a webhook run: the body, the bound request and the node and delivery it came through.
	 *
	 * @param array $trigger The stored trigger.
	 * @param array $call    The parsed body under `payload`, the bound request and the delivery id.
	 *
	 * @return array<string, mixed>
	 */
	private static function runContext(array $trigger, array $call): array {
		return [
			'payload' => $call['payload'],
			FlowWebhookRequest::KEY => $call['request'],
			'webhook' => ['nodeId' => $trigger['node'], 'deliveryId' => $call['delivery']],
		];
	}//end runContext()

	/**
	 * Queue the run of a flow, or null when it is refused.
	 *
	 * @param string $flowId  The flow uuid.
	 * @param array  $context The run context.
	 *
	 * @return FlowRun|null
	 */
	private function startRun(string $flowId, array $context): ?FlowRun {
		try {
			return $this->running->runs->queueRun(
				flowId: $flowId,
				options: new FlowRunQueueOptions(subject: [], trigger: self::TRIGGER, context: $context)
			);
		} catch (Throwable $e) {
			$this->running->logger->warning(
				message: '[FlowWebhookController] A signed call was not run: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => $flowId]
			);
			return null;
		}
	}//end startRun()

	/**
	 * The run id remembered for a delivery key.
	 *
	 * @param string $token       The address token.
	 * @param string $deliveryKey The delivery key.
	 *
	 * @return mixed
	 */
	private function rememberedRunId(string $token, string $deliveryKey): mixed {
		if ($this->deliveries->caches->isAvailable() === true || $this->deliveries->durable === null) {
			return $this->deliveries->caches->createDistributed('openregister-flow-hooks')->get($deliveryKey);
		}

		$found = $this->deliveries->durable->remembered(
			scope: self::DELIVERY_SCOPE,
			key: $deliveryKey,
			binding: self::deliveryBinding(token: $token)
		);
		return ($found['answer']['runId'] ?? null);
	}//end rememberedRunId()

	/**
	 * The run id of a delivery already seen, or null.
	 *
	 * @param string $token       The address token.
	 * @param string $deliveryKey The delivery key.
	 *
	 * @return string|null
	 */
	private function seenDelivery(string $token, string $deliveryKey): ?string {
		$runId = $this->rememberedRunId(token: $token, deliveryKey: $deliveryKey);

		if (is_string($runId) === false || $runId === '') {
			return null;
		}

		return $runId;
	}//end seenDelivery()

	/**
	 * Remember the run a delivery started.
	 *
	 * @param array{token: string, key: string} $delivery The address token and the delivery key.
	 * @param string                            $runId    The run uuid.
	 *
	 * @return void
	 */
	private function rememberDelivery(array $delivery, string $runId): void {
		if ($this->deliveries->caches->isAvailable() === true || $this->deliveries->durable === null) {
			$this->deliveries->caches->createDistributed('openregister-flow-hooks')->set($delivery['key'], $runId, self::DELIVERY_TTL);
			return;
		}

		$this->rememberDurably(delivery: $delivery, runId: $runId);
	}//end rememberDelivery()

	/**
	 * Remember the run a delivery started in the durable store; a failure is logged, not thrown.
	 *
	 * @param array{token: string, key: string} $delivery The address token and the delivery key.
	 * @param string                            $runId    The run uuid.
	 *
	 * @return void
	 */
	private function rememberDurably(array $delivery, string $runId): void {
		try {
			$this->deliveries->durable->remember(
				scope: self::DELIVERY_SCOPE,
				key: $delivery['key'],
				binding: self::deliveryBinding(token: $delivery['token']),
				answer: ['runId' => $runId]
			);
		} catch (Throwable $e) {
			$this->running->logger->warning(
				message: '[FlowWebhookController] Could not remember a delivery id; a repeat will start a new run: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end rememberDurably()

	/**
	 * What a durable delivery record is bound to.
	 *
	 * @param string $token The address token.
	 *
	 * @return string
	 */
	private static function deliveryBinding(string $token): string {
		return hash('sha256', 'flow-webhook|' . $token);
	}//end deliveryBinding()
}//end class

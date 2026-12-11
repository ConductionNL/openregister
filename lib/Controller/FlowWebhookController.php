<?php

/**
 * The public address of incoming-webhook flow triggers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * `#[PublicPage]` because the caller is another system with no account here.
 * The signature over the raw body is the only credential, and it is checked
 * before the body is parsed or anything is queued. A bad or missing
 * signature, an unknown token, a disabled flow and a refused run all answer
 * the same 404, so the address reveals nothing and a refused call leaves no
 * run. The body is data: it becomes the run's input as parsed JSON and is
 * never evaluated.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\FlowWebhookCallReaders;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Kernel\Contracts\IdempotentAnswerStoreInterface;
use OCA\OpenRegister\Service\Flow\FlowRunAdvancerInterface;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowWebhookRequest;
use OCA\OpenRegister\Service\Flow\FlowWebhookResponse;
use OCA\OpenRegister\Service\Flow\IncomingRequestParts;
use OCA\OpenRegister\Service\Flow\FlowWebhookSecrets;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;
use OCA\OpenRegister\Service\Flow\Nodes\WebhookAuthentication;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\ICacheFactory;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Accepts a signed call and queues one run of the addressed flow.
 *
 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
class FlowWebhookController extends Controller {

	/**
	 * The largest body accepted, in bytes.
	 *
	 * @var integer
	 */
	public const MAX_BODY = 1048576;

	/**
	 * How long a delivery id is remembered, in seconds.
	 *
	 * @var integer
	 */
	public const DELIVERY_TTL = 86400;

	/**
	 * The signature header.
	 *
	 * @var string
	 */
	public const SIGNATURE_HEADER = 'X-OpenRegister-Signature';

	/**
	 * The delivery id header.
	 *
	 * @var string
	 */
	public const DELIVERY_HEADER = 'X-Delivery-Id';

	/**
	 * The scope delivery ids are remembered under in the durable store.
	 *
	 * @var string
	 */
	public const DELIVERY_SCOPE = 'flow-webhook-delivery';

	/**
	 * Where a trigger that declares `secret` expects the secret.
	 */
	public const SECRET_HEADER = 'X-OpenRegister-Secret';

	/**
	 * The run trigger name of a webhook-fired run.
	 *
	 * @var string
	 */
	public const TRIGGER = 'webhook';

	/**
	 * Constructor.
	 *
	 * @param string                  $appName  App id.
	 * @param IRequest                $request  The call.
	 * @param FlowWebhookCallReaders  $call     Reads the call's raw body, bounded, and its headers and query.
	 * @param FlowWebhookSecrets      $secrets  Finds the trigger and its secret by token.
	 * @param FlowMapperInterface     $flows    Loads the addressed flow.
	 * @param FlowRunServiceInterface $runs     The run queue.
	 * @param ICacheFactory           $caches   Remembers delivery ids.
	 * @param LoggerInterface         $logger   Logs a refused run.
	 * @param FlowRunAdvancerInterface $advancer Runs a call inline when its trigger declares a response.
	 * @param IdempotentAnswerStoreInterface|null $deliveries Remembers delivery ids durably when no distributed cache is configured.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly FlowWebhookCallReaders $call,
		private readonly FlowWebhookSecrets $secrets,
		private readonly FlowMapperInterface $flows,
		private readonly FlowRunServiceInterface $runs,
		private readonly ICacheFactory $caches,
		private readonly LoggerInterface $logger,
		private readonly ?FlowRunAdvancerInterface $advancer=null,
		private readonly ?IdempotentAnswerStoreInterface $deliveries=null,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Receive a call on a trigger's address.
	 *
	 * @param string $token The address token.
	 * @param string $path  What follows the token in the address, bound as `request.path`.
	 *
	 * @return JSONResponse 202 with `runId`; 401 for a missing or wrong shared secret; 404 for anything else
	 *                      refused; 413 for an oversize body; 400 for a body that is not JSON.
	 *
	 * @spec openspec/changes/flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#requirement-an-incoming-webhook-trigger-starts-a-flow-from-a-signed-call-by-another-system
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function receive(string $token, string $path=''): JSONResponse {
		$raw = $this->call->body->read(max: (self::MAX_BODY + 1));
		if (strlen($raw) > self::MAX_BODY) {
			return new JSONResponse(['error' => 'The body is larger than 1 MB.'], Http::STATUS_REQUEST_ENTITY_TOO_LARGE);
		}

		$trigger = $this->secrets->find(token: $token);
		if ($trigger === null) {
			return self::notFound();
		}

		$node = $this->liveNode(flowUuid: $trigger['flow'], nodeId: $trigger['node'], token: $token);
		if ($node === null) {
			return self::notFound();
		}

		$refusal = $this->refusal(config: (array)($node['config'] ?? []), raw: $raw, secret: $trigger['secret']);
		if ($refusal !== null) {
			return $refusal;
		}

		$input = json_decode($raw, true);
		if ($raw !== '' && json_last_error() !== JSON_ERROR_NONE) {
			return new JSONResponse(['error' => 'The body must be JSON.'], Http::STATUS_BAD_REQUEST);
		}

		$parts = ($this->call->parts ?? new IncomingRequestParts());
		$bound = FlowWebhookRequest::bind(
			method: $parts->httpMethod(),
			path: $path,
			query: $parts->query(),
			headers: $parts->headers(),
			body: $input
		);

		$queued = $this->queue(trigger: $trigger, token: $token, input: $input, bound: $bound);
		if (($queued instanceof FlowRun) === false) {
			return $queued;
		}

		$response = FlowWebhookResponse::declared(config: (array)($node['config'] ?? []));
		if ($response === null) {
			return self::accepted(run: $queued);
		}

		return $this->answer(response: $response, run: $queued);
	}//end receive()

	/**
	 * Queue the run, or answer the run a repeated delivery already started.
	 *
	 * @param array{flow: string, node: string, secret: string} $trigger The trigger.
	 * @param string                                            $token   The address token.
	 * @param mixed                                             $input   The parsed body.
	 * @param array<string, mixed>                              $bound   The call, as `context.request` carries it.
	 *
	 * @return JSONResponse|FlowRun The queued run, or the answer when nothing new was queued.
	 */
	private function queue(array $trigger, string $token, mixed $input, array $bound): JSONResponse|FlowRun {
		$delivery = trim((string)$this->request->getHeader(self::DELIVERY_HEADER));
		$deliveryKey = md5($token . '|' . $delivery);
		if ($delivery !== '') {
			$seen = $this->seenDelivery(token: $token, deliveryKey: $deliveryKey);
			if ($seen !== null) {
				return new JSONResponse(['runId' => $seen], Http::STATUS_ACCEPTED);
			}
		}

		try {
			$run = $this->runs->queueRun(
				flowId: $trigger['flow'],
				options: new FlowRunQueueOptions(
					subject: [],
					trigger: self::TRIGGER,
					context: [
						'payload' => $input,
						FlowWebhookRequest::KEY => $bound,
						'webhook' => ['nodeId' => $trigger['node'], 'deliveryId' => $delivery],
					]
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowWebhookController] A signed call was not run: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => $trigger['flow']]
			);
			return self::notFound();
		}

		if ($delivery !== '') {
			$this->rememberDelivery(token: $token, deliveryKey: $deliveryKey, runId: (string)$run->getUuid());
		}

		return $run;
	}//end queue()

	/**
	 * The run id stored for a delivery key: from the distributed cache when there is one, else from the delivery store.
	 *
	 * @param string $token       The webhook token.
	 * @param string $deliveryKey The delivery key.
	 *
	 * @return mixed The stored run id, or null.
	 */
	private function rememberedRunId(string $token, string $deliveryKey): mixed {
		if ($this->caches->isAvailable() === true || $this->deliveries === null) {
			return $this->caches->createDistributed('openregister-flow-hooks')->get($deliveryKey);
		}

		$found = $this->deliveries->remembered(scope: self::DELIVERY_SCOPE, key: $deliveryKey, binding: self::deliveryBinding(token: $token));
		return ($found['answer']['runId'] ?? null);
	}//end rememberedRunId()

	/**
	 * The run a delivery id already started, or null.
	 *
	 * Read from the distributed cache when one is configured, otherwise from
	 * the durable app-data store: a null cache would queue every repeat as a
	 * new run without saying so.
	 *
	 * @param string $token       The address token.
	 * @param string $deliveryKey The hashed token and delivery id.
	 *
	 * @return string|null The run id, or null when this delivery is new.
	 *
	 * @spec openspec/changes/flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#requirement-an-incoming-webhook-trigger-starts-a-flow-from-a-signed-call-by-another-system
	 */
	private function seenDelivery(string $token, string $deliveryKey): ?string {
		$runId = $this->rememberedRunId(token: $token, deliveryKey: $deliveryKey);

		if (is_string($runId) === false || $runId === '') {
			return null;
		}

		return $runId;
	}//end seenDelivery()

	/**
	 * Remember which run a delivery id started, for DELIVERY_TTL seconds.
	 *
	 * @param string $token       The address token.
	 * @param string $deliveryKey The hashed token and delivery id.
	 * @param string $runId       The queued run.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#requirement-an-incoming-webhook-trigger-starts-a-flow-from-a-signed-call-by-another-system
	 */
	private function rememberDelivery(string $token, string $deliveryKey, string $runId): void {
		if ($this->caches->isAvailable() === true || $this->deliveries === null) {
			$this->caches->createDistributed('openregister-flow-hooks')->set($deliveryKey, $runId, self::DELIVERY_TTL);
			return;
		}

		try {
			$this->deliveries->remember(
				scope: self::DELIVERY_SCOPE,
				key: $deliveryKey,
				binding: self::deliveryBinding(token: $token),
				answer: ['runId' => $runId]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowWebhookController] Could not remember a delivery id; a repeat will start a new run: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end rememberDelivery()

	/**
	 * What a remembered delivery is bound to: the trigger address it came in on.
	 *
	 * @param string $token The address token.
	 *
	 * @return string The binding.
	 */
	private static function deliveryBinding(string $token): string {
		return hash('sha256', 'flow-webhook|' . $token);
	}//end deliveryBinding()

	/**
	 * The 202 for a queued run.
	 *
	 * @param FlowRun $run The queued run.
	 *
	 * @return JSONResponse
	 */
	private static function accepted(FlowRun $run): JSONResponse {
		return new JSONResponse(['runId' => (string)$run->getUuid()], Http::STATUS_ACCEPTED);
	}//end accepted()

	/**
	 * Run a queued call inline and answer with the trigger's declared response.
	 *
	 * A run that throws or does not complete answers 500 with its id, never a
	 * success with an empty body.
	 *
	 * @param array<string, mixed> $response The declared response.
	 * @param FlowRun              $run      The queued run.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-returns-a-result
	 */
	private function answer(array $response, FlowRun $run): JSONResponse {
		$answer = FlowWebhookResponse::failed(run: $run);
		if ($this->advancer !== null) {
			try {
				$answer = FlowWebhookResponse::render(response: $response, run: $this->advancer->advance(run: $run, rethrow: true));
			} catch (Throwable $e) {
				$this->logger->warning(
					message: '[FlowWebhookController] A call that expects an answer failed: ' . $e->getMessage(),
					context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $run->getUuid()]
				);
			}
		}

		$json = new JSONResponse($answer['body'], $answer['status']);
		foreach ($answer['headers'] as $name => $value) {
			$json->addHeader($name, $value);
		}

		return $json;
	}//end answer()

	/**
	 * Whether the flow is enabled and still carries this trigger with this token.
	 *
	 * @param string $flowUuid The flow.
	 * @param string $nodeId   The trigger node.
	 * @param string $token    The address token.
	 *
	 * @return array<string, mixed>|null The trigger node, or null when it is not live.
	 */
	private function liveNode(string $flowUuid, string $nodeId, string $token): ?array {
		try {
			$flow = $this->flows->findByUuid(uuid: $flowUuid);
		} catch (Throwable $e) {
			return null;
		}

		if ($flow->canDispatch() === false) {
			return null;
		}

		foreach (($flow->getNodes() ?? []) as $node) {
			if (is_array($node) === true
				&& ($node['type'] ?? null) === TriggerWebhookNode::TYPE
				&& (string)($node['id'] ?? '') === $nodeId
				&& (string)($node['config']['token'] ?? '') === $token
			) {
				return $node;
			}
		}

		return null;
	}//end liveNode()

	/**
	 * The answer to a call that fails its trigger's declared check, or null when it passes.
	 *
	 * Fails closed: a method the trigger does not know refuses, and `none` passes
	 * only when the trigger declares it. A bad signature answers the same 404 as an
	 * unknown address, as it always has; a missing or wrong shared secret answers 401.
	 *
	 * @param array<string, mixed> $config The trigger node's config.
	 * @param string               $raw    The raw body.
	 * @param string               $secret The trigger's secret.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-authenticates-its-caller
	 */
	private function refusal(array $config, string $raw, string $secret): ?JSONResponse {
		$method = WebhookAuthentication::of(config: $config);
		if ($method === TriggerWebhookNode::AUTH_NONE) {
			return null;
		}

		if ($method === TriggerWebhookNode::AUTH_SECRET) {
			$given = (string)$this->request->getHeader(self::SECRET_HEADER);
			if ($secret !== '' && $given !== '' && hash_equals($secret, $given) === true) {
				return null;
			}

			return new JSONResponse(['error' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		if ($method === TriggerWebhookNode::AUTH_SIGNATURE
			&& $secret !== ''
			&& self::signed(raw: $raw, secret: $secret, header: (string)$this->request->getHeader(self::SIGNATURE_HEADER)) === true
		) {
			return null;
		}

		return self::notFound();
	}//end refusal()

	/**
	 * Whether the header holds the HMAC-SHA256 of the raw body under the secret.
	 *
	 * @param string $raw    The raw body.
	 * @param string $secret The trigger's secret.
	 * @param string $header The signature header, hex, optionally prefixed `sha256=`.
	 *
	 * @return bool
	 */
	private static function signed(string $raw, string $secret, string $header): bool {
		$given = strtolower(trim($header));
		if (str_starts_with($given, 'sha256=') === true) {
			$given = substr($given, 7);
		}

		return $given !== '' && hash_equals(hash_hmac('sha256', $raw, $secret), $given) === true;
	}//end signed()

	/**
	 * The one answer to every refused call.
	 *
	 * @return JSONResponse
	 */
	private static function notFound(): JSONResponse {
		return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
	}//end notFound()
}//end class

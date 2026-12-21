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

use OCA\OpenRegister\Controller\Support\FlowWebhookControllerServices;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowCredentialIdentity;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowWebhookRequest;
use OCA\OpenRegister\Service\Flow\FlowWebhookResponse;
use OCA\OpenRegister\Service\Flow\IncomingRequestParts;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;
use OCA\OpenRegister\Service\Flow\Nodes\WebhookAuthentication;
use OCA\OpenRegister\Service\Flow\Nodes\WebhookTriggerOptions;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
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
	 * The delivery id header read when a trigger declares no `deliveryId` rule.
	 *
	 * @var string
	 */
	public const DELIVERY_HEADER = WebhookTriggerOptions::DEFAULT_DELIVERY_HEADER;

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
	 * @param string                        $appName  App id.
	 * @param IRequest                      $request  The call.
	 * @param FlowWebhookControllerServices $services The call readers, delivery-id stores, trigger lookup and run starters.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly FlowWebhookControllerServices $services,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Receive a call on a trigger's address.
	 *
	 * @param string $token The address token.
	 * @param string $path  What follows the token in the address, bound as `request.path`.
	 *
	 * @return JSONResponse 202 with `runId`; 401 for a missing or wrong shared secret or profile signature; 404 for
	 *                      anything else refused; 413 for an oversize body; 400 for a body that is not JSON.
	 *
	 * @spec openspec/changes/flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#requirement-an-incoming-webhook-trigger-starts-a-flow-from-a-signed-call-by-another-system
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function receive(string $token, string $path=''): JSONResponse {
		$raw = $this->services->call->body->read(max: (self::MAX_BODY + 1));
		if (strlen($raw) > self::MAX_BODY) {
			return new JSONResponse(['error' => 'The body is larger than 1 MB.'], Http::STATUS_REQUEST_ENTITY_TOO_LARGE);
		}

		$admitted = $this->admitted(token: $token, raw: $raw);
		if ($admitted instanceof JSONResponse) {
			return $admitted;
		}

		$input = json_decode($raw, true);
		if (self::isMalformed(raw: $raw) === true) {
			return new JSONResponse(['error' => 'The body must be JSON.'], Http::STATUS_BAD_REQUEST);
		}

		$config = (array)($admitted['node']['config'] ?? []);
		$queued = $this->queue(
			trigger: $admitted['trigger'],
			token: $token,
			input: $input,
			call: [
				'request' => $this->boundRequest(path: $path, input: $input),
				'delivery' => WebhookTriggerOptions::deliveryIdOf(config: $config, headers: $this->headers(), body: $input),
			]
		);
		if (($queued instanceof FlowRun) === false) {
			return $queued;
		}

		return $this->respond(config: $config, run: $queued);
	}//end receive()

	/**
	 * Answer a GET that checks the address, when the trigger declares a challenge.
	 *
	 * Starts no run. The value is echoed only when it whole-matches the trigger's pattern.
	 *
	 * @param string $token The address token.
	 * @param string $path  What follows the token in the address; ignored.
	 *
	 * @return DataDisplayResponse|JSONResponse 200 with the value as plain text; 404 for anything else.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-answers-a-get-challenge-and-reads-its-delivery-id-where-the-caller-puts-it
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $path is bound by the route that carries a path after the token.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function challenge(string $token, string $path=''): DataDisplayResponse|JSONResponse {
		$trigger = $this->services->targets->secrets->find(token: $token);
		$live    = null;
		if ($trigger !== null) {
			$live = $this->liveNode(trigger: $trigger, token: $token);
		}

		$answer = null;
		if ($live !== null) {
			$parts  = ($this->services->call->parts ?? new IncomingRequestParts());
			$answer = WebhookTriggerOptions::challengeAnswer(config: (array)($live['node']['config'] ?? []), query: $parts->query());
		}

		if ($answer === null) {
			return self::notFound();
		}

		return new DataDisplayResponse($answer, Http::STATUS_OK, ['Content-Type' => 'text/plain; charset=utf-8']);
	}//end challenge()

	/**
	 * Whether a non-empty body failed the json_decode() just made of it.
	 *
	 * @param string $raw The raw body, decoded right before this call.
	 *
	 * @return bool True when the body is not JSON.
	 */
	private static function isMalformed(string $raw): bool {
		return $raw !== '' && json_last_error() !== JSON_ERROR_NONE;
	}//end isMalformed()

	/**
	 * The trigger and its live node for a call that passes the trigger's check, or the refusal.
	 *
	 * @param string $token The address token.
	 * @param string $raw   The raw body.
	 *
	 * @return JSONResponse|array{trigger: array{flow: string, node: string, secret: string}, node: array<string, mixed>, identity: string}
	 */
	private function admitted(string $token, string $raw): JSONResponse|array {
		$trigger = $this->services->targets->secrets->find(token: $token);
		if ($trigger === null) {
			return self::notFound();
		}

		$live = $this->liveNode(trigger: $trigger, token: $token);
		if ($live === null) {
			return self::notFound();
		}

		$target  = ['trigger' => $trigger] + $live;
		$refusal = $this->refusal(target: $target, raw: $raw);
		if ($refusal !== null) {
			return $refusal;
		}

		return $target;
	}//end admitted()

	/**
	 * The call, as `context.request` carries it.
	 *
	 * @param string $path  What follows the token in the address.
	 * @param mixed  $input The parsed body.
	 *
	 * @return array<string, mixed>
	 */
	private function boundRequest(string $path, mixed $input): array {
		$parts = ($this->services->call->parts ?? new IncomingRequestParts());

		return FlowWebhookRequest::bind(parts: $parts, path: $path, body: $input);
	}//end boundRequest()

	/**
	 * Answer a queued run: the trigger's declared response when it has one, else the 202.
	 *
	 * @param array<string, mixed> $config The trigger node's config.
	 * @param FlowRun              $run    The queued run.
	 *
	 * @return JSONResponse
	 */
	private function respond(array $config, FlowRun $run): JSONResponse {
		$response = FlowWebhookResponse::declared(config: $config);
		if ($response === null) {
			return self::accepted(run: $run);
		}

		return $this->answer(response: $response, run: $run);
	}//end respond()

	/**
	 * Queue the run, or answer the run a repeated delivery already started.
	 *
	 * @param array{flow: string, node: string, secret: string}                 $trigger The trigger.
	 * @param string                                                            $token   The address token.
	 * @param mixed                                                             $input   The parsed body.
	 * @param array{request: array<string, mixed>, delivery: string}            $call    The call as `context.request` carries it,
	 *                                                                                   and its delivery id (empty when none).
	 *
	 * @return JSONResponse|FlowRun The queued run, or the answer when nothing new was queued.
	 */
	private function queue(array $trigger, string $token, mixed $input, array $call): JSONResponse|FlowRun {
		$delivery    = $call['delivery'];
		$deliveryKey = md5($token . '|' . $delivery);
		if ($delivery !== '') {
			$seen = $this->seenDelivery(token: $token, deliveryKey: $deliveryKey);
			if ($seen !== null) {
				return new JSONResponse(['runId' => $seen], Http::STATUS_ACCEPTED);
			}
		}

		$run = $this->startRun(
			flowId: $trigger['flow'],
			context: [
				'payload' => $input,
				FlowWebhookRequest::KEY => $call['request'],
				'webhook' => ['nodeId' => $trigger['node'], 'deliveryId' => $delivery],
			]
		);
		if ($run === null) {
			return self::notFound();
		}

		if ($delivery !== '') {
			$this->rememberDelivery(token: $token, deliveryKey: $deliveryKey, runId: (string)$run->getUuid());
		}

		return $run;
	}//end queue()

	/**
	 * Queue a webhook run of the flow with the given context.
	 *
	 * @param string               $flowId  The flow.
	 * @param array<string, mixed> $context The run context: payload, bound request and webhook details.
	 *
	 * @return FlowRun|null The queued run, or null when it could not be queued (logged).
	 */
	private function startRun(string $flowId, array $context): ?FlowRun {
		try {
			return $this->services->running->runs->queueRun(
				flowId: $flowId,
				options: new FlowRunQueueOptions(subject: [], trigger: self::TRIGGER, context: $context)
			);
		} catch (Throwable $e) {
			$this->services->running->logger->warning(
				message: '[FlowWebhookController] A signed call was not run: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => $flowId]
			);
			return null;
		}
	}//end startRun()

	/**
	 * The run id stored for a delivery key: from the distributed cache when there is one, else from the delivery store.
	 *
	 * @param string $token       The webhook token.
	 * @param string $deliveryKey The delivery key.
	 *
	 * @return mixed The stored run id, or null.
	 */
	private function rememberedRunId(string $token, string $deliveryKey): mixed {
		if ($this->services->deliveries->caches->isAvailable() === true || $this->services->deliveries->durable === null) {
			return $this->services->deliveries->caches->createDistributed('openregister-flow-hooks')->get($deliveryKey);
		}

		$found = $this->services->deliveries->durable->remembered(
			scope: self::DELIVERY_SCOPE,
			key: $deliveryKey,
			binding: self::deliveryBinding(token: $token)
		);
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
		if ($this->services->deliveries->caches->isAvailable() === true || $this->services->deliveries->durable === null) {
			$this->services->deliveries->caches->createDistributed('openregister-flow-hooks')->set($deliveryKey, $runId, self::DELIVERY_TTL);
			return;
		}

		try {
			$this->services->deliveries->durable->remember(
				scope: self::DELIVERY_SCOPE,
				key: $deliveryKey,
				binding: self::deliveryBinding(token: $token),
				answer: ['runId' => $runId]
			);
		} catch (Throwable $e) {
			$this->services->running->logger->warning(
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
		if ($this->services->running->advancer !== null) {
			try {
				$answer = FlowWebhookResponse::render(response: $response, run: $this->services->running->advancer->advance(run: $run, rethrow: true));
			} catch (Throwable $e) {
				$this->services->running->logger->warning(
					message: '[FlowWebhookController] A call that expects an answer failed: ' . $e->getMessage(),
					context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $run->getUuid()]
				);
			}
		}

		return self::rendered(answer: $answer);
	}//end answer()

	/**
	 * A rendered answer as a JSON response, with its headers.
	 *
	 * @param array{body: mixed, status: int, headers: array<string, string>} $answer The rendered answer.
	 *
	 * @return JSONResponse
	 */
	private static function rendered(array $answer): JSONResponse {
		$json = new JSONResponse(self::jsonBody(body: $answer['body']), $answer['status']);
		foreach ($answer['headers'] as $name => $value) {
			$json->addHeader($name, $value);
		}

		return $json;
	}//end rendered()

	/**
	 * A rendered body as a value JSONResponse encodes the same way.
	 *
	 * An expression yields JSON values; any other object is encoded as its
	 * public properties, which is what json_encode() makes of it, and a
	 * resource has no JSON form.
	 *
	 * @param mixed $body The rendered body.
	 *
	 * @return array<array-key, mixed>|string|int|float|bool|\stdClass|\JsonSerializable|null
	 */
	private static function jsonBody(mixed $body): array|string|int|float|bool|\stdClass|\JsonSerializable|null {
		return match (true) {
			$body === null, is_scalar($body) === true, is_array($body) === true => $body,
			$body instanceof \stdClass, $body instanceof \JsonSerializable => $body,
			is_object($body) === true => get_object_vars($body),
			default => null,
		};
	}//end jsonBody()

	/**
	 * Whether the flow is enabled and still carries this trigger with this token.
	 *
	 * @param array{flow: string, node: string, secret: string} $trigger The trigger: its flow and node.
	 * @param string                                            $token   The address token.
	 *
	 * @return array{node: array<string, mixed>, identity: string}|null The trigger node and the identity the flow's
	 *                                                                  credentials resolve as, or null when it is not live.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `FlowCredentialIdentity::resolve()` is a named constructor.
	 */
	private function liveNode(array $trigger, string $token): ?array {
		$nodeId = $trigger['node'];
		try {
			$flow = $this->services->targets->flows->findByUuid(uuid: $trigger['flow']);
		} catch (Throwable $e) {
			return null;
		}

		if ($flow->canDispatch() === false) {
			return null;
		}

		$node = self::nodeWith(nodes: ($flow->getNodes() ?? []), want: ['id' => $nodeId, 'token' => $token]);
		if ($node === null) {
			return null;
		}

		$runAs = trim((string)($node['config']['runAs'] ?? ''));

		return ['node' => $node, 'identity' => (string)FlowCredentialIdentity::resolve(flow: $flow, runAs: $runAs)];
	}//end liveNode()

	/**
	 * The webhook trigger node with this id and token, or null.
	 *
	 * @param array<int|string, mixed>         $nodes The flow's nodes.
	 * @param array{id: string, token: string} $want  The node id and address token.
	 *
	 * @return array<string, mixed>|null The node, or null when none matches.
	 */
	private static function nodeWith(array $nodes, array $want): ?array {
		foreach ($nodes as $node) {
			if (self::isWantedNode(node: $node, want: $want) === true) {
				return $node;
			}
		}

		return null;
	}//end nodeWith()

	/**
	 * Whether a node is the webhook trigger with this id and token.
	 *
	 * @param mixed                            $node The node.
	 * @param array{id: string, token: string} $want The node id and address token.
	 *
	 * @return bool True when it matches.
	 */
	private static function isWantedNode(mixed $node, array $want): bool {
		return is_array($node) === true
			&& ($node['type'] ?? null) === TriggerWebhookNode::TYPE
			&& (string)($node['id'] ?? '') === $want['id']
			&& (string)($node['config']['token'] ?? '') === $want['token'];
	}//end isWantedNode()

	/**
	 * The answer to a call that fails its trigger's declared check, or null when it passes.
	 *
	 * Fails closed: a method the trigger does not know refuses, and `none` passes
	 * only when the trigger declares it. A bad signature answers the same 404 as an
	 * unknown address, as it always has; a missing or wrong shared secret, or a call
	 * that fails the trigger's verification profile, answers 401.
	 *
	 * @param array{trigger: array{flow: string, node: string, secret: string}, node: array<string, mixed>, identity: string} $target The trigger,
	 *                                                                                                            whose secret is checked, its
	 *                                                                                                            live node, whose config
	 *                                                                                                            declares the check, and the
	 *                                                                                                            flow's credential identity.
	 * @param string                                                                                         $raw    The raw body.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-authenticates-its-caller
	 */
	private function refusal(array $target, string $raw): ?JSONResponse {
		$secret = $target['trigger']['secret'];
		$method = WebhookAuthentication::of(config: (array)($target['node']['config'] ?? []));
		if ($method === TriggerWebhookNode::AUTH_NONE) {
			return null;
		}

		if ($method === TriggerWebhookNode::AUTH_SECRET) {
			return $this->secretRefusal(secret: $secret);
		}

		if ($method === TriggerWebhookNode::AUTH_SIGNATURE) {
			return $this->signatureRefusal(secret: $secret, raw: $raw);
		}

		if ($method === TriggerWebhookNode::AUTH_PROFILE) {
			return $this->profileRefusal(config: (array)($target['node']['config'] ?? []), identity: $target['identity'], raw: $raw);
		}

		return self::notFound();
	}//end refusal()

	/**
	 * The 401 for a call that fails the trigger's verification profile, or null when it passes.
	 *
	 * No verifier, a malformed profile, no credential identity and every broker refusal refuse.
	 *
	 * @param array<string, mixed> $config   The trigger node's config.
	 * @param string               $identity The flow's credential identity.
	 * @param string               $raw      The raw body.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
	 */
	private function profileRefusal(array $config, string $identity, string $raw): ?JSONResponse {
		$verifier = $this->services->targets->verifier;
		if ($verifier !== null && $verifier->admits(config: $config, raw: $raw, headers: $this->headers(), actingUserId: $identity) === true) {
			return null;
		}

		return new JSONResponse(['error' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
	}//end profileRefusal()

	/**
	 * The call's headers, names lower-cased.
	 *
	 * @return array<string, string>
	 */
	private function headers(): array {
		$parts = ($this->services->call->parts ?? new IncomingRequestParts());

		return $parts->headers();
	}//end headers()

	/**
	 * The 404 for a call whose body does not carry the trigger's signature, or null when it does.
	 *
	 * An empty stored secret signs nothing: it refuses rather than opens.
	 *
	 * @param string $secret The trigger's secret.
	 * @param string $raw    The raw body.
	 *
	 * @return JSONResponse|null
	 */
	private function signatureRefusal(string $secret, string $raw): ?JSONResponse {
		if ($secret !== ''
			&& self::signed(raw: $raw, secret: $secret, header: (string)$this->request->getHeader(self::SIGNATURE_HEADER)) === true
		) {
			return null;
		}

		return self::notFound();
	}//end signatureRefusal()

	/**
	 * The 401 for a call without the trigger's shared secret, or null when it carries it.
	 *
	 * @param string $secret The trigger's secret; empty never matches.
	 *
	 * @return JSONResponse|null
	 */
	private function secretRefusal(string $secret): ?JSONResponse {
		$given = (string)$this->request->getHeader(self::SECRET_HEADER);
		if ($secret !== '' && $given !== '' && hash_equals($secret, $given) === true) {
			return null;
		}

		return new JSONResponse(['error' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
	}//end secretRefusal()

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

<?php

/**
 * Decides whether a call on a webhook address may start a run.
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

use OCA\OpenRegister\Service\Flow\FlowCredentialIdentity;
use OCA\OpenRegister\Service\Flow\WebhookCall;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;
use OCA\OpenRegister\Service\Flow\Nodes\WebhookAuthentication;
use OCA\OpenRegister\Service\Flow\Nodes\WebhookChallenge;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Finds the live trigger node of a token and checks the call's credential.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
final class FlowWebhookAdmission {

	/**
	 * The signature header.
	 *
	 * @var string
	 */
	public const SIGNATURE_HEADER = 'X-OpenRegister-Signature';

	/**
	 * Where a trigger that declares `secret` expects the secret.
	 *
	 * @var string
	 */
	public const SECRET_HEADER = 'X-OpenRegister-Secret';

	/**
	 * Constructor.
	 *
	 * @param FlowWebhookTargets     $targets The trigger lookup.
	 * @param FlowWebhookCallReaders $call    The call readers.
	 */
	public function __construct(
		private readonly FlowWebhookTargets $targets,
		private readonly FlowWebhookCallReaders $call,
	) {
	}//end __construct()

	/**
	 * The call's headers, lower-cased.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	public function headers(): array {
		return $this->call->incoming()->headers();
	}//end headers()

	/**
	 * The trigger, its live node and the acting identity, or the refusal.
	 *
	 * @param string   $token   The address token.
	 * @param string   $raw     The raw body.
	 * @param IRequest $request The call.
	 *
	 * @return JSONResponse|array The refusal, or the admitted target.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	public function admitted(string $token, string $raw, IRequest $request): JSONResponse|array {
		$trigger = $this->targets->secrets->find(token: $token);
		if ($trigger === null) {
			return self::notFound();
		}

		$live = $this->liveNode(trigger: $trigger, token: $token);
		if ($live === null) {
			return self::notFound();
		}

		$target  = ['trigger' => $trigger] + $live;
		$refusal = $this->refusal(target: $target, raw: $raw, request: $request);
		if ($refusal !== null) {
			return $refusal;
		}

		return $target;
	}//end admitted()

	/**
	 * The text a verification handshake on this address expects, if any.
	 *
	 * @param string $token The address token.
	 *
	 * @return string|null The answer, or null when the address answers nothing.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	public function challenge(string $token): ?string {
		$trigger = $this->targets->secrets->find(token: $token);
		if ($trigger === null) {
			return null;
		}

		$live = $this->liveNode(trigger: $trigger, token: $token);
		if ($live === null) {
			return null;
		}

		return WebhookChallenge::answer(config: (array)($live['node']['config'] ?? []), query: $this->call->incoming()->query());
	}//end challenge()

	/**
	 * The 404 every refused call gets.
	 *
	 * @return JSONResponse
	 */
	private static function notFound(): JSONResponse {
		return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
	}//end notFound()

	/**
	 * The live trigger node of a flow and the identity it runs as.
	 *
	 * @param array  $trigger The stored trigger.
	 * @param string $token   The address token.
	 *
	 * @return array|null The node and identity, or null when the flow cannot be dispatched.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `FlowCredentialIdentity::resolve()` is a named constructor.
	 */
	private function liveNode(array $trigger, string $token): ?array {
		$nodeId = $trigger['node'];
		try {
			$flow = $this->targets->flows->findByUuid(uuid: $trigger['flow']);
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

		return [
			'node'     => $node,
			'identity' => (string)FlowCredentialIdentity::resolve(flow: $flow, runAs: $runAs),
			'app'      => trim((string)$flow->getApp()),
		];
	}//end liveNode()

	/**
	 * The webhook node with this id and token.
	 *
	 * @param array $nodes The flow's nodes.
	 * @param array $want  The wanted id and token.
	 *
	 * @return array|null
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
	 * Whether a node is the wanted webhook trigger.
	 *
	 * @param mixed $node The node.
	 * @param array $want The wanted id and token.
	 *
	 * @return boolean
	 */
	private static function isWantedNode(mixed $node, array $want): bool {
		return is_array($node) === true
			&& ($node['type'] ?? null) === TriggerWebhookNode::TYPE
			&& (string)($node['id'] ?? '') === $want['id']
			&& (string)($node['config']['token'] ?? '') === $want['token'];
	}//end isWantedNode()

	/**
	 * The refusal of a call, or null when its credential is good.
	 *
	 * @param array    $target  The trigger, node and identity.
	 * @param string   $raw     The raw body.
	 * @param IRequest $request The call.
	 *
	 * @return JSONResponse|null
	 */
	private function refusal(array $target, string $raw, IRequest $request): ?JSONResponse {
		$secret = $target['trigger']['secret'];
		$config = (array)($target['node']['config'] ?? []);

		return match (WebhookAuthentication::of(config: $config)) {
			TriggerWebhookNode::AUTH_NONE => null,
			TriggerWebhookNode::AUTH_SECRET => self::secretRefusal(secret: $secret, given: (string)$request->getHeader(self::SECRET_HEADER)),
			TriggerWebhookNode::AUTH_SIGNATURE => self::signatureRefusal(
				secret: $secret,
				raw: $raw,
				header: (string)$request->getHeader(self::SIGNATURE_HEADER)
			),
			TriggerWebhookNode::AUTH_PROFILE => $this->profileRefusal(
				config: $config,
				call: new WebhookCall(raw: $raw, headers: $this->headers(), actingUserId: $target['identity'], appId: $target['app'])
			),
			default => self::notFound(),
		};
	}//end refusal()

	/**
	 * Refuse unless the profile verifier admits the call.
	 *
	 * @param array       $config The node config.
	 * @param WebhookCall $call   The call.
	 *
	 * @return JSONResponse|null
	 */
	private function profileRefusal(array $config, WebhookCall $call): ?JSONResponse {
		$verifier = $this->targets->verifier;
		if ($verifier !== null && $verifier->admits(config: $config, call: $call) === true) {
			return null;
		}

		return new JSONResponse(['error' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
	}//end profileRefusal()

	/**
	 * Refuse unless the body carries a valid signature.
	 *
	 * @param string $secret The shared secret.
	 * @param string $raw    The raw body.
	 * @param string $header The signature header.
	 *
	 * @return JSONResponse|null
	 */
	private static function signatureRefusal(string $secret, string $raw, string $header): ?JSONResponse {
		if ($secret !== '' && self::signed(raw: $raw, secret: $secret, header: $header) === true) {
			return null;
		}

		return self::notFound();
	}//end signatureRefusal()

	/**
	 * Refuse unless the shared secret header matches.
	 *
	 * @param string $secret The shared secret.
	 * @param string $given  The secret the call carries.
	 *
	 * @return JSONResponse|null
	 */
	private static function secretRefusal(string $secret, string $given): ?JSONResponse {
		if ($secret !== '' && $given !== '' && hash_equals($secret, $given) === true) {
			return null;
		}

		return new JSONResponse(['error' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
	}//end secretRefusal()

	/**
	 * Whether the header is the HMAC-SHA256 of the body.
	 *
	 * @param string $raw    The raw body.
	 * @param string $secret The shared secret.
	 * @param string $header The signature header.
	 *
	 * @return boolean
	 */
	private static function signed(string $raw, string $secret, string $header): bool {
		$given = strtolower(trim($header));
		if (str_starts_with($given, 'sha256=') === true) {
			$given = substr($given, 7);
		}

		return $given !== '' && hash_equals(hash_hmac('sha256', $raw, $secret), $given) === true;
	}//end signed()
}//end class

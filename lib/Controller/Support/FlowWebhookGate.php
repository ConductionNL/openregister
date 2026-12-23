<?php

/**
 * FlowWebhookGate: which webhook node a call names, and whether its authentication admits it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;
use OCA\OpenRegister\Service\Flow\Nodes\WebhookAuthentication;
use OCA\OpenRegister\Service\Flow\WebhookCall;
use OCA\OpenRegister\Service\Flow\WebhookProfileVerifier;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The admission of an incoming flow webhook call: finds the live trigger node a token names and refuses
 * a call whose secret or signature does not hold. Split out of FlowWebhookController.
 *
 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
final class FlowWebhookGate {

	/**
	 * The signature header.
	 *
	 * @var string
	 */
	public const SIGNATURE_HEADER = 'X-OpenRegister-Signature';

	/**
	 * Where a trigger that declares `secret` expects the secret.
	 */
	public const SECRET_HEADER = 'X-OpenRegister-Secret';

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request  The call: its secret and signature headers.
	 * @param WebhookProfileVerifier|null $verifier Checks a call against a trigger's verification profile; null refuses every such call.
	 * @param array<string, string>       $headers  The call's headers, names lower-cased.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly ?WebhookProfileVerifier $verifier = null,
		private readonly array $headers = [],
	) {
	}//end __construct()


	/**
	 * The webhook trigger node with this id and token, or null.
	 *
	 * @param array<int|string, mixed>         $nodes The flow's nodes.
	 * @param array{id: string, token: string} $want  The node id and address token.
	 *
	 * @return array<string, mixed>|null The node, or null when none matches.
	 *
	 * @spec openspec/changes/flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#requirement-an-incoming-webhook-trigger-starts-a-flow-from-a-signed-call-by-another-system
	 */
	public function nodeWith(array $nodes, array $want): ?array {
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
	 * unknown address, as it always has; a missing or wrong shared secret answers 401.
	 *
	 * @param array{trigger: array{flow: string, node: string, secret: string}, node: array<string, mixed>, identity: string, app: string} $target The trigger, whose secret
	 *                                                                                                            is checked, and its live node,
	 *                                                                                                            whose config declares the check.
	 * @param string                                                                                         $raw    The raw body.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-authenticates-its-caller
	 */
	public function refusal(array $target, string $raw): ?JSONResponse {
		$secret = $target['trigger']['secret'];
		$config = (array)($target['node']['config'] ?? []);

		return match (WebhookAuthentication::of(config: $config)) {
			TriggerWebhookNode::AUTH_NONE => null,
			TriggerWebhookNode::AUTH_SECRET => $this->secretRefusal(secret: $secret),
			TriggerWebhookNode::AUTH_SIGNATURE => $this->signatureRefusal(secret: $secret, raw: $raw),
			TriggerWebhookNode::AUTH_PROFILE => $this->profileRefusal(
				config: $config,
				call: new WebhookCall(raw: $raw, headers: $this->headers, actingUserId: $target['identity'], appId: $target['app'])
			),
			default => self::notFoundAnswer(),
		};
	}//end refusal()

	/**
	 * The 401 for a call that fails the trigger's verification profile, or null when it passes.
	 *
	 * No verifier, a malformed profile, no credential identity and every broker refusal refuse.
	 *
	 * @param array<string, mixed> $config The trigger node's config.
	 * @param WebhookCall          $call   The call and the flow's credential identity.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
	 */
	private function profileRefusal(array $config, WebhookCall $call): ?JSONResponse {
		if ($this->verifier !== null && $this->verifier->admits(config: $config, call: $call) === true) {
			return null;
		}

		return new JSONResponse(['error' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
	}//end profileRefusal()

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
			&& $this->signed(raw: $raw, secret: $secret) === true
		) {
			return null;
		}

		return self::notFoundAnswer();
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
	 * Whether the signature header (hex, optionally prefixed `sha256=`) holds the HMAC-SHA256 of the raw body under the secret.
	 *
	 * @param string $raw    The raw body.
	 * @param string $secret The trigger's secret.
	 *
	 * @return bool
	 */
	private function signed(string $raw, string $secret): bool {
		$given = strtolower(trim((string)$this->request->getHeader(self::SIGNATURE_HEADER)));
		if (str_starts_with($given, 'sha256=') === true) {
			$given = substr($given, 7);
		}

		return $given !== '' && hash_equals(hash_hmac('sha256', $raw, $secret), $given) === true;
	}//end signed()

	/**
	 * The 404 a refused or unknown call gets: it names nothing about the hook.
	 *
	 * @return JSONResponse The response.
	 */
	private static function notFoundAnswer(): JSONResponse {
		return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
	}//end notFoundAnswer()
}//end class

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

use OCA\OpenRegister\Service\Flow\WebhookCall;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;
use OCA\OpenRegister\Service\Flow\Nodes\WebhookAuthentication;
use OCA\OpenRegister\Service\Flow\Nodes\WebhookChallenge;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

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
	 * Finds the live trigger node of an address token.
	 *
	 * @var FlowWebhookLiveTarget
	 */
	private readonly FlowWebhookLiveTarget $live;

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
		$this->live = new FlowWebhookLiveTarget(targets: $targets);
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
	 * @param string              $token    The address token.
	 * @param FlowWebhookDelivery $delivery The call as it arrived.
	 *
	 * @return JSONResponse|array The refusal, or the admitted target.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	public function admitted(string $token, FlowWebhookDelivery $delivery): JSONResponse|array {
		$target = $this->live->find(token: $token);
		if ($target === null) {
			return self::notFound();
		}

		$refusal = $this->refusal(target: $target, delivery: $delivery);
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
		$target = $this->live->find(token: $token);
		if ($target === null) {
			return null;
		}

		return WebhookChallenge::answer(config: (array)($target['node']['config'] ?? []), query: $this->call->incoming()->query());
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
	 * The refusal of a call, or null when its credential is good.
	 *
	 * @param array               $target   The trigger, node and identity.
	 * @param FlowWebhookDelivery $delivery The call as it arrived.
	 *
	 * @return JSONResponse|null
	 */
	private function refusal(array $target, FlowWebhookDelivery $delivery): ?JSONResponse {
		$secret = $target['trigger']['secret'];
		$config = (array)($target['node']['config'] ?? []);

		return match (WebhookAuthentication::of(config: $config)) {
			TriggerWebhookNode::AUTH_NONE => null,
			TriggerWebhookNode::AUTH_SECRET => self::secretRefusal(secret: $secret, given: $delivery->header(name: self::SECRET_HEADER)),
			TriggerWebhookNode::AUTH_SIGNATURE => self::signatureRefusal(secret: $secret, delivery: $delivery),
			TriggerWebhookNode::AUTH_PROFILE => $this->profileCallRefusal(target: $target, raw: $delivery->raw),
			default => self::notFound(),
		};
	}//end refusal()

	/**
	 * The refusal of a call to a profile-authenticated address, or null; the call acts as the node's identity.
	 *
	 * @param array  $target The trigger, node, identity and app.
	 * @param string $raw    The raw body.
	 *
	 * @return JSONResponse|null
	 */
	private function profileCallRefusal(array $target, string $raw): ?JSONResponse {
		return $this->profileRefusal(
			config: (array)($target['node']['config'] ?? []),
			call: new WebhookCall(raw: $raw, headers: $this->headers(), actingUserId: $target['identity'], appId: $target['app'])
		);
	}//end profileCallRefusal()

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
	 * @param string              $secret   The shared secret.
	 * @param FlowWebhookDelivery $delivery The call as it arrived.
	 *
	 * @return JSONResponse|null
	 */
	private static function signatureRefusal(string $secret, FlowWebhookDelivery $delivery): ?JSONResponse {
		if ($secret !== '' && $delivery->signedWith(secret: $secret) === true) {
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
}//end class

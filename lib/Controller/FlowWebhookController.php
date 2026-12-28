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
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\FlowWebhookCall;
use OCA\OpenRegister\Controller\Support\FlowWebhookControllerServices;
use OCA\OpenRegister\Controller\Support\FlowWebhookDelivery;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Accepts a signed call and queues one run of the addressed flow.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
class FlowWebhookController extends Controller {

	/**
	 * The largest body accepted, in bytes.
	 *
	 * @var integer
	 */
	public const MAX_BODY = 1048576;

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
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#requirement-an-incoming-webhook-trigger-starts-a-flow-from-a-signed-call-by-another-system
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function receive(string $token, string $path=''): JSONResponse {
		$raw      = $this->services->call->body->read(max: (self::MAX_BODY + 1));
		$admitted = $this->admittedTarget(token: $token, raw: $raw);
		if ($admitted instanceof JSONResponse) {
			return $admitted;
		}

		return $this->services->queueing->accept(
			target: $admitted,
			received: new FlowWebhookCall(token: $token, path: $path, input: json_decode($raw, true), headers: $this->services->admission->headers())
		);
	}//end receive()

	/**
	 * The flow target the call is admitted to, or the refusal: a body over 1 MB, a refused call, or a body that is not JSON, in that order.
	 *
	 * @param string $token The webhook token.
	 * @param string $raw   The body as read, at most one byte over the limit.
	 *
	 * @return JSONResponse|array The refusal, or the admitted target.
	 */
	private function admittedTarget(string $token, string $raw): JSONResponse|array {
		if (strlen($raw) > self::MAX_BODY) {
			return new JSONResponse(['error' => 'The body is larger than 1 MB.'], Http::STATUS_REQUEST_ENTITY_TOO_LARGE);
		}

		$admitted = $this->services->admission->admitted(
			token: $token,
			delivery: new FlowWebhookDelivery(raw: $raw, request: $this->request)
		);
		if ($admitted instanceof JSONResponse) {
			return $admitted;
		}

		if (self::isMalformed(raw: $raw) === true) {
			return new JSONResponse(['error' => 'The body must be JSON.'], Http::STATUS_BAD_REQUEST);
		}

		return $admitted;
	}//end admittedTarget()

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
		$answer = $this->services->admission->challenge(token: $token);
		if ($answer === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		return new DataDisplayResponse($answer, Http::STATUS_OK, ['Content-Type' => 'text/plain; charset=utf-8']);
	}//end challenge()

	/**
	 * Whether a non-empty body is not valid JSON.
	 *
	 * @param string $raw The raw body.
	 *
	 * @return bool True when the body is not JSON.
	 */
	private static function isMalformed(string $raw): bool {
		return $raw !== '' && json_validate($raw) === false;
	}//end isMalformed()
}//end class

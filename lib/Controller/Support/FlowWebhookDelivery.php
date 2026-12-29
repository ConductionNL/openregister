<?php

/**
 * OpenRegister FlowWebhookDelivery
 *
 * The raw body and request of one call on a flow webhook trigger's address, before it is admitted.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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

use OCP\IRequest;

/**
 * One call as it arrived: its raw body and the request that carries its credential headers.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
final class FlowWebhookDelivery {

	/**
	 * Constructor.
	 *
	 * @param string   $raw     The raw body.
	 * @param IRequest $request The call.
	 */
	public function __construct(
		public readonly string $raw,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * One header of the call, or '' when it is absent.
	 *
	 * @param string $name The header name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	public function header(string $name): string {
		return (string)$this->request->getHeader($name);
	}//end header()

	/**
	 * Whether the signature header is the HMAC-SHA256 of the body under the secret.
	 *
	 * @param string $secret The shared secret.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	public function signedWith(string $secret): bool {
		$given = strtolower(trim($this->header(name: FlowWebhookAdmission::SIGNATURE_HEADER)));
		if (str_starts_with($given, 'sha256=') === true) {
			$given = substr($given, 7);
		}

		return $given !== '' && hash_equals(hash_hmac('sha256', $this->raw, $secret), $given) === true;
	}//end signedWith()
}//end class

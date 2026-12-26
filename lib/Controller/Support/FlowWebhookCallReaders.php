<?php

/**
 * The readers the flow webhook endpoint reads an incoming call through.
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
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Flow\IncomingRequestParts;

/**
 * Bundles the bounded raw-body reader and the header and query reader of one webhook call.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class FlowWebhookCallReaders {

	/**
	 * Bundle the readers.
	 *
	 * @param RawRequestBody            $body  Reads the raw body, bounded.
	 * @param IncomingRequestParts|null $parts Reads the call's headers and query; null reads the server globals.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function __construct(
		public readonly RawRequestBody $body,
		public readonly ?IncomingRequestParts $parts=null,
	) {
	}//end __construct()

	/**
	 * The call's parts, or an empty reader when none was supplied.
	 *
	 * @return IncomingRequestParts
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	public function incoming(): IncomingRequestParts {
		return ($this->parts ?? new IncomingRequestParts());
	}//end incoming()
}//end class

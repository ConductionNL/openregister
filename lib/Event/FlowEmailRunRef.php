<?php

/**
 * The flow and run that sent one flow email.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-every-sent-email-is-announced-to-listeners
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

/**
 * The flow and the run that sent one flow email, when known.
 *
 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-every-sent-email-is-announced-to-listeners
 */
final readonly class FlowEmailRunRef {
	/**
	 * Constructor.
	 *
	 * @param ?string $flowId The flow the sending run belongs to.
	 * @param ?string $runId  The run that sent the email.
	 */
	public function __construct(
		public ?string $flowId,
		public ?string $runId,
	) {
	}//end __construct()
}//end class

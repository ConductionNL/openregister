<?php

/**
 * Where a sent flow email came from: the flow, run and step, and the user the run acted as.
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
 * Where a sent flow email came from: the flow, run and step, and the user the run acted as.
 *
 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-every-sent-email-is-announced-to-listeners
 */
final class FlowEmailOrigin {
	/**
	 * The flow the sending run belongs to.
	 *
	 * @var string|null
	 */
	public readonly ?string $flowId;

	/**
	 * The run that sent the email.
	 *
	 * @var string|null
	 */
	public readonly ?string $runId;

	/**
	 * The step that sent the email: the node id when known, otherwise the node type.
	 *
	 * @var string
	 */
	public readonly string $stepName;

	/**
	 * The user the run acted as, the sender of record.
	 *
	 * @var string
	 */
	public readonly string $actingUser;

	/**
	 * Constructor.
	 *
	 * @param FlowEmailRunRef $run    The flow and run that sent the email.
	 * @param FlowEmailSender $sender The step that sent it and the user the run acted as.
	 */
	public function __construct(FlowEmailRunRef $run, FlowEmailSender $sender) {
		$this->flowId     = $run->flowId;
		$this->runId      = $run->runId;
		$this->stepName   = $sender->stepName;
		$this->actingUser = $sender->actingUser;
	}//end __construct()
}//end class

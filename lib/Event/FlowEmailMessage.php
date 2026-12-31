<?php

/**
 * One sent flow email: who it went to and what it said.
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
 * One sent flow email: who it went to and what it said.
 *
 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-every-sent-email-is-announced-to-listeners
 */
final class FlowEmailMessage {
	/**
	 * Who the email went to: an address for an external recipient, a uid for a user.
	 *
	 * @var string
	 */
	public readonly string $recipient;

	/**
	 * Whether the recipient was a Nextcloud user or an external address.
	 *
	 * @var string
	 */
	public readonly string $channelKind;

	/**
	 * The rendered subject.
	 *
	 * @var string
	 */
	public readonly string $subject;

	/**
	 * The rendered body, as sent.
	 *
	 * @var string
	 */
	public readonly string $body;

	/**
	 * Constructor.
	 *
	 * @param FlowEmailRecipient $to      Who the email went to, and through which kind of channel.
	 * @param FlowEmailContent   $content The rendered subject and body.
	 */
	public function __construct(FlowEmailRecipient $to, FlowEmailContent $content) {
		$this->recipient   = $to->recipient;
		$this->channelKind = $to->channelKind;
		$this->subject     = $content->subject;
		$this->body        = $content->body;
	}//end __construct()
}//end class

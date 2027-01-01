<?php
/**
 * MailChannelInterface: one role of MessageChannelsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Notifications
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Notifications;

use OCA\OpenRegister\Notifications\Service\Notification\MailAddressee;
use OCA\OpenRegister\Notifications\Service\Notification\MailContent;

/**
 * Mail a user by uid or an addressee without an account, and say whether it went out.
 */
interface MailChannelInterface {

	/**
	 * A send that went out.
	 */
	public const OUTCOME_DISPATCHED = 'dispatched';

	/**
	 * A send the channel's kill switch stopped.
	 */
	public const OUTCOME_KILL_SWITCH = 'kill-switch';

	/**
	 * Mail a user by uid.
	 *
	 * @param string $uid     The recipient's uid.
	 * @param string $subject The subject.
	 * @param string $body    The body.
	 *
	 * @return string One of the OUTCOME_* constants.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	public function send(string $uid, string $subject, string $body): string;

	/**
	 * Mail an addressee that may have no account.
	 *
	 * @param MailAddressee $addressee The address and display name.
	 * @param MailContent   $content   The subject and body.
	 *
	 * @return string One of the OUTCOME_* constants.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function sendMailTo(MailAddressee $addressee, MailContent $content): string;
}//end interface

<?php

/**
 * The optional collaborators of the email sender.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\OutboundMailLinkRecorderInterface;

/**
 * The email sender's optional collaborators: the channel kill switch and the
 * outbound link writer. Either may be absent.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final readonly class EmailSenderOptions {
	/**
	 * Constructor.
	 *
	 * @param NotificationChannelPolicy|null         $channelPolicy The subsystem's per-channel kill switches; null means enabled.
	 * @param OutboundMailLinkRecorderInterface|null $outboundLinks Writes the outbound link of a mail bound to an object; null writes none.
	 */
	public function __construct(
		public ?NotificationChannelPolicy $channelPolicy = null,
		public ?OutboundMailLinkRecorderInterface $outboundLinks = null,
	) {
	}//end __construct()
}//end class

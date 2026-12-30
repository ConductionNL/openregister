<?php

/**
 * MessageDispatcherInterface: what callers outside the Service component use of MessageDispatchProvider.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Notifications
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Notifications;

/**
 * Sends one outbound message through a configured OpenConnector source.
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md
 */
interface MessageDispatcherInterface {

	/**
	 * The seeded source the e-mail channel sends through (send-at-on-the-messaging-leaf D-4).
	 *
	 * @var string
	 */
	public const EMAIL_SOURCE = 'smtp-mail';

	/**
	 * Dispatch one message.
	 *
	 * @param string          $source  The seeded source slug to send through (one of ALLOWED_SOURCES).
	 * @param OutboundMessage $message The path relative to the source base URL, the provider-shaped body
	 *                                 and optional extra request headers.
	 *
	 * @return array<string,mixed> `{ status: 'sent', response }` on success, or `{ unavailable: true, cause }`.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md
	 */
	public function dispatch(string $source, OutboundMessage $message): array;

	/**
	 * The admin-owned configuration of one allowed source, such as the send path and sender id of an SMS source.
	 *
	 * @param string $source The seeded source slug (one of ALLOWED_SOURCES).
	 *
	 * @return array<string,mixed> The source's configuration, or an empty array for an unknown, missing or unreachable source.
	 *
	 * @spec openspec/changes/notification-sms-channel/specs/notificatie-engine/spec.md
	 */
	public function configurationOf(string $source): array;
}//end interface

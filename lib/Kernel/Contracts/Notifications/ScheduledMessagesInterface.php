<?php
/**
 * ScheduledMessagesInterface: store a message to be sent later.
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

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Schedule a send for the sweep, optionally bound to an object.
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
 */
interface ScheduledMessagesInterface {

	/**
	 * Store a send for later and answer the stored message.
	 *
	 * @param array<string, mixed> $message channel, source, path, body, headers, sendAt (ISO 8601).
	 * @param ObjectEntity|null    $object  The object the message is bound to, if any.
	 * @param DateTimeImmutable    $now     The moment of the request.
	 *
	 * @return array<string, mixed> The stored message.
	 *
	 * @throws \InvalidArgumentException When sendAt is not a date or not in the future.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	public function schedule(array $message, ?ObjectEntity $object, DateTimeImmutable $now): array;
}//end interface

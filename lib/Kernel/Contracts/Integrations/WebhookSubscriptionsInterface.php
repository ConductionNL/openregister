<?php
/**
 * WebhookSubscriptionsInterface: lists, adds and changes the instance's webhook subscriptions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * The webhook subscriptions Integrations delivers, as plain arrays.
 *
 * Integrations owns the webhook rows and their delivery; the notifications annotation
 * installer (Configuration) declares persistent webhooks through this port.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
interface WebhookSubscriptionsInterface {

	/**
	 * Every webhook subscription, serialised (the secret masked).
	 *
	 * @return array<int, array<string, mixed>> One array per subscription, each with at least `id` and `name`.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function subscriptions(): array;

	/**
	 * Add a webhook subscription.
	 *
	 * @param array<string, mixed> $definition The subscription's fields (name, url, method, events, ...).
	 *
	 * @return int The new subscription's id.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function subscribe(array $definition): int;

	/**
	 * Change an existing webhook subscription.
	 *
	 * @param int                  $webhookId  The subscription's id.
	 * @param array<string, mixed> $definition The fields to write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function resubscribe(int $webhookId, array $definition): void;
}//end interface

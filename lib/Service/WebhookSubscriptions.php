<?php
/**
 * WebhookSubscriptions: the webhook subscriptions port over the webhook mapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\WebhookSubscriptionsInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Reads and writes webhook rows for callers in other areas, which see arrays only.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class WebhookSubscriptions implements WebhookSubscriptionsInterface {

	/**
	 * Constructor.
	 *
	 * @param WebhookMapperInterface $webhooks The webhook rows.
	 */
	public function __construct(
		private readonly WebhookMapperInterface $webhooks,
	) {
	}//end __construct()

	/**
	 * Every webhook subscription, serialised (the secret masked).
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	#[\Override]
	public function subscriptions(): array {
		$rows = [];
		foreach ($this->webhooks->findAll(ListQuery::unbounded()) as $webhook) {
			$rows[] = $webhook->jsonSerialize();
		}

		return $rows;
	}//end subscriptions()

	/**
	 * Add a webhook subscription.
	 *
	 * @param array<string, mixed> $definition The subscription's fields.
	 *
	 * @return int The new subscription's id.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	#[\Override]
	public function subscribe(array $definition): int {
		return (int) $this->webhooks->createFromArray($definition)->getId();
	}//end subscribe()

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
	#[\Override]
	public function resubscribe(int $webhookId, array $definition): void {
		$this->webhooks->updateFromArray($webhookId, $definition);
	}//end resubscribe()
}//end class

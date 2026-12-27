<?php

/**
 * Unit tests for WebhookPayloadFilter.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Service\WebhookPayloadFilter;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
class WebhookPayloadFilterTest extends TestCase {

	/**
	 * A webhook with the given filters.
	 *
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return Webhook The webhook.
	 */
	private function webhook(array $filters): Webhook {
		$webhook = new Webhook();
		$webhook->setFiltersArray($filters);
		return $webhook;
	}//end webhook()

	public function testAWebhookWithoutFiltersPassesEveryPayload(): void {
		$this->assertTrue((new WebhookPayloadFilter())->passes(webhook: $this->webhook(filters: []), payload: ['a' => 1]));
	}//end testAWebhookWithoutFiltersPassesEveryPayload()

	public function testANestedKeyMustHoldTheExactValue(): void {
		$filter  = new WebhookPayloadFilter();
		$webhook = $this->webhook(filters: ['object.register' => 'zaken']);

		$this->assertTrue($filter->passes(webhook: $webhook, payload: ['object' => ['register' => 'zaken']]));
		$this->assertFalse($filter->passes(webhook: $webhook, payload: ['object' => ['register' => 'other']]));
		$this->assertFalse($filter->passes(webhook: $webhook, payload: ['object' => []]));
	}//end testANestedKeyMustHoldTheExactValue()

	public function testAListFilterAcceptsAnyOfItsValues(): void {
		$filter  = new WebhookPayloadFilter();
		$webhook = $this->webhook(filters: ['status' => ['open', 'closed']]);

		$this->assertTrue($filter->passes(webhook: $webhook, payload: ['status' => 'closed']));
		$this->assertFalse($filter->passes(webhook: $webhook, payload: ['status' => 'draft']));
	}//end testAListFilterAcceptsAnyOfItsValues()
}//end class

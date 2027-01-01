<?php

/**
 * Tests for WebhookDeliveryGuards: the owned-webhook view and the app withhold, held together.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\OwnedWebhookView;
use OCA\OpenRegister\Service\Webhook\WebhookDeliveryWithhold;
use OCA\OpenRegister\Service\WebhookDeliveryGuards;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WebhookDeliveryGuards::class)]
final class WebhookDeliveryGuardsTest extends TestCase {

	/**
	 * The guards keep the view and the withhold they were given.
	 *
	 * @return void
	 */
	public function testItHoldsTheViewAndTheWithhold(): void {
		$view     = $this->createMock(OwnedWebhookView::class);
		$withhold = $this->createMock(WebhookDeliveryWithhold::class);

		$guards = new WebhookDeliveryGuards(ownedView: $view, withhold: $withhold);

		$this->assertSame($view, $guards->ownedView);
		$this->assertSame($withhold, $guards->withhold);
	}//end testItHoldsTheViewAndTheWithhold()

	/**
	 * Without arguments neither guard is set.
	 *
	 * @return void
	 */
	public function testBothGuardsAreOptional(): void {
		$guards = new WebhookDeliveryGuards();

		$this->assertNull($guards->ownedView);
		$this->assertNull($guards->withhold);
	}//end testBothGuardsAreOptional()
}//end class

<?php

/**
 * WebhookService: a target URL without a host neither redacts the preview nor names a breaker.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Kernel\Contracts\DependencyBreakerInterface;
use OCA\OpenRegister\Service\WebhookService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\WebhookService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
final class WebhookServiceUrlEdgesTest extends TestCase {

	/**
	 * The service without its HTTP plumbing; the breakers are set when given.
	 *
	 * @param DependencyBreakerInterface|null $breakers The breakers
	 *
	 * @return WebhookService
	 */
	private function service(?DependencyBreakerInterface $breakers=null): WebhookService {
		$service = (new \ReflectionClass(WebhookService::class))->newInstanceWithoutConstructor();
		(function (?DependencyBreakerInterface $breakers): void {
			$this->breakers = $breakers;
		})->call($service, $breakers);

		return $service;
	}//end service()

	/**
	 * A URL without a host is not treated as private: a short body is previewed as it is.
	 *
	 * @return void
	 */
	public function testAHostlessUrlPreviewsTheBody(): void {
		$preview = (new \ReflectionMethod(WebhookService::class, 'previewResponseBody'))
			->invoke($this->service(), '{"ok":true}', 'not a url');

		$this->assertSame('{"ok":true}', $preview);
	}//end testAHostlessUrlPreviewsTheBody()

	/**
	 * A webhook whose URL names no host has no receiver breaker.
	 *
	 * @return void
	 */
	public function testAHostlessUrlHasNoBreakerKey(): void {
		$breakers = $this->createMock(DependencyBreakerInterface::class);
		$breakers->expects($this->never())->method('webhookKey');

		$webhook = new Webhook();
		$webhook->setUrl('/relative/path');

		$key = (new \ReflectionMethod(WebhookService::class, 'receiverBreakerKey'))->invoke($this->service($breakers), $webhook);

		$this->assertNull($key);
	}//end testAHostlessUrlHasNoBreakerKey()
}//end class

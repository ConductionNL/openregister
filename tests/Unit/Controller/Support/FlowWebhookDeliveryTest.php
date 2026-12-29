<?php

/**
 * Unit tests for FlowWebhookDelivery.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\FlowWebhookDelivery;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A delivery reads its headers from the request and checks the body's HMAC-SHA256 signature.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\FlowWebhookDelivery::class)]
final class FlowWebhookDeliveryTest extends TestCase {

	/**
	 * A delivery over a request that answers the given headers.
	 *
	 * @param string                $raw     The raw body.
	 * @param array<string, string> $headers The headers the request carries.
	 *
	 * @return FlowWebhookDelivery
	 */
	private function delivery(string $raw, array $headers): FlowWebhookDelivery {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(fn (string $name): string => ($headers[$name] ?? ''));

		return new FlowWebhookDelivery(raw: $raw, request: $request);
	}

	/**
	 * The body and a present header read back; an absent header is ''.
	 *
	 * @return void
	 */
	public function testTheBodyAndHeadersReadBack(): void {
		$delivery = $this->delivery(raw: '{"a":1}', headers: ['X-OpenRegister-Secret' => 's3cret']);

		$this->assertSame('{"a":1}', $delivery->raw);
		$this->assertSame('s3cret', $delivery->header(name: 'X-OpenRegister-Secret'));
		$this->assertSame('', $delivery->header(name: 'X-Other'));
	}

	/**
	 * Signature headers and whether they sign the body under the secret.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function signatures(): array {
		$good = hash_hmac('sha256', '{"a":1}', 'k');

		return [
			'prefixed'             => ['sha256=' . $good, true],
			'bare'                 => [$good, true],
			'upper case, padded'   => ['  SHA256=' . strtoupper($good) . ' ', true],
			'wrong secret'         => ['sha256=' . hash_hmac('sha256', '{"a":1}', 'other'), false],
			'other body'           => ['sha256=' . hash_hmac('sha256', '{"a":2}', 'k'), false],
			'missing'              => ['', false],
			'prefix only'          => ['sha256=', false],
		];
	}

	/**
	 * Only the HMAC-SHA256 of this body under this secret counts as signed.
	 *
	 * @param string $header The signature header.
	 * @param bool   $signed Whether it signs the body.
	 *
	 * @return void
	 */
	#[DataProvider('signatures')]
	public function testOnlyTheBodysHmacUnderTheSecretIsSigned(string $header, bool $signed): void {
		$delivery = $this->delivery(raw: '{"a":1}', headers: ['X-OpenRegister-Signature' => $header]);

		$this->assertSame($signed, $delivery->signedWith(secret: 'k'));
	}
}//end class

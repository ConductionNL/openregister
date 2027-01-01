<?php

/**
 * Tests for WebhookResponseBodyPreview: the log-safe preview of a webhook response body.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Webhook
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Webhook;

use OCA\OpenRegister\Service\Webhook\WebhookResponseBodyPreview;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Webhook\WebhookResponseBodyPreview::class)]
final class WebhookResponseBodyPreviewTest extends TestCase {

	/**
	 * The hosts the private-host check was asked about.
	 *
	 * @var list<string>
	 */
	private array $asked = [];

	private function preview(bool $private = false): WebhookResponseBodyPreview {
		return new WebhookResponseBodyPreview(
			isPrivateHost: function (string $host) use ($private): bool {
				$this->asked[] = $host;
				return $private;
			}
		);
	}

	public function testAShortBodyFromAPublicHostIsKeptWhole(): void {
		$this->assertSame('{"ok":true}', $this->preview()->preview(body: '{"ok":true}', url: 'https://Hooks.Example.org/in'));
		$this->assertSame(['hooks.example.org'], $this->asked);
	}

	public function testABodyAtTheCapIsKeptWhole(): void {
		$body = str_repeat('a', WebhookResponseBodyPreview::PREVIEW_BYTES);

		$this->assertSame($body, $this->preview()->preview(body: $body, url: 'https://hooks.example.org/in'));
	}

	public function testABodyPastTheCapIsTruncatedWithAMarker(): void {
		$body = str_repeat('a', WebhookResponseBodyPreview::PREVIEW_BYTES).'secret-tail';

		$preview = $this->preview()->preview(body: $body, url: 'https://hooks.example.org/in');

		$this->assertSame(str_repeat('a', 1024).'... [truncated]', $preview);
		$this->assertStringNotContainsString('secret-tail', $preview);
	}

	public function testABodyFromAPrivateHostIsRedacted(): void {
		$preview = $this->preview(private: true)->preview(body: 'internal data', url: 'http://10.0.0.5/admin');

		$this->assertSame(WebhookResponseBodyPreview::REDACTED, $preview);
		$this->assertSame(['10.0.0.5'], $this->asked);
	}

	public function testAUrlWithoutAHostIsNotCheckedAndOnlyCapped(): void {
		$this->assertSame('body', $this->preview(private: true)->preview(body: 'body', url: 'not a url'));
		$this->assertSame([], $this->asked);
	}
}//end class

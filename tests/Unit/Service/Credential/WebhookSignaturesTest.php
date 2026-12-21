<?php

/**
 * WebhookSignatures accepts exactly the deliveries whose HMAC-SHA256 matches, per scheme.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\WebhookDelivery;
use OCA\OpenRegister\Service\Credential\WebhookSignatures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WebhookSignatures::class)]
#[UsesClass(WebhookDelivery::class)]
class WebhookSignaturesTest extends TestCase {

	private const BODY = '{"action":"opened"}';

	private function delivery(string $scheme, array $headers): WebhookDelivery {
		return (new WebhookDelivery(scheme: $scheme, payload: self::BODY))->withHeaders($headers);
	}

	public function testAGithubSignatureOverTheBodyMatches(): void {
		$sig = 'sha256=' . hash_hmac('sha256', self::BODY, 's3cret');

		$this->assertTrue((new WebhookSignatures())->matches($this->delivery(WebhookDelivery::SCHEME_GITHUB, ['X-Hub-Signature-256' => $sig]), 's3cret'));
		$this->assertTrue((new WebhookSignatures())->matches($this->delivery(WebhookDelivery::SCHEME_GITHUB, ['X-Hub-Signature-256' => strtoupper($sig)]), 's3cret'), 'hex case does not matter');
	}

	public function testAWrongSecretMissingHeaderOrMissingPrefixIsRefused(): void {
		$sig = hash_hmac('sha256', self::BODY, 's3cret');
		$signatures = new WebhookSignatures();

		$this->assertFalse($signatures->matches($this->delivery(WebhookDelivery::SCHEME_GITHUB, ['X-Hub-Signature-256' => 'sha256=' . $sig]), 'other'));
		$this->assertFalse($signatures->matches($this->delivery(WebhookDelivery::SCHEME_GITHUB, []), 's3cret'));
		$this->assertFalse($signatures->matches($this->delivery(WebhookDelivery::SCHEME_GITHUB, ['X-Hub-Signature-256' => $sig]), 's3cret'), 'the sha256= prefix is required');
		$this->assertFalse($signatures->matches($this->delivery('unknown-scheme', ['X-Hub-Signature-256' => 'sha256=' . $sig]), 's3cret'));
	}

	public function testAJiraSignatureIsReadFromItsOwnHeader(): void {
		$sig = 'sha256=' . hash_hmac('sha256', self::BODY, 's3cret');
		$signatures = new WebhookSignatures();

		$this->assertTrue($signatures->matches($this->delivery(WebhookDelivery::SCHEME_JIRA, ['X-Hub-Signature' => $sig]), 's3cret'));
		$this->assertFalse($signatures->matches($this->delivery(WebhookDelivery::SCHEME_JIRA, ['X-Hub-Signature-256' => $sig]), 's3cret'));
	}

	public function testATempoSignatureCoversTheBodyFollowedByTheTimestamp(): void {
		$signatures = new WebhookSignatures();
		$sig = hash_hmac('sha256', self::BODY . '1700000000', 's3cret');

		$this->assertTrue($signatures->matches($this->delivery(WebhookDelivery::SCHEME_TEMPO, ['Tempo-Signature' => $sig, 'Tempo-Timestamp' => '1700000000']), 's3cret'));
		$this->assertFalse($signatures->matches($this->delivery(WebhookDelivery::SCHEME_TEMPO, ['Tempo-Signature' => $sig, 'Tempo-Timestamp' => '1700000001']), 's3cret'));
		$this->assertFalse($signatures->matches($this->delivery(WebhookDelivery::SCHEME_TEMPO, ['Tempo-Signature' => $sig]), 's3cret'), 'no timestamp, nothing to verify');
	}

	public function testAGithubAppConnectionDocumentSignsWithItsWebhookSecret(): void {
		$sig = 'sha256=' . hash_hmac('sha256', self::BODY, 'app-hook');
		$document = json_encode(['appId' => 7, 'webhookSecret' => 'app-hook']);

		$this->assertTrue((new WebhookSignatures())->matches($this->delivery(WebhookDelivery::SCHEME_GITHUB, ['X-Hub-Signature-256' => $sig]), $document));
	}

	public function testTempoTriesEverySharedSecretOfAJsonObject(): void {
		$sig = hash_hmac('sha256', self::BODY . '5', 'second');
		$headers = ['Tempo-Signature' => $sig, 'Tempo-Timestamp' => '5'];
		$signatures = new WebhookSignatures();

		$this->assertTrue($signatures->matches($this->delivery(WebhookDelivery::SCHEME_TEMPO, $headers), json_encode(['a' => 'first', 'b' => 'second', 'c' => ''])));
		$this->assertFalse($signatures->matches($this->delivery(WebhookDelivery::SCHEME_TEMPO, $headers), json_encode(['a' => 'first', 'c' => ''])));
		$this->assertFalse($signatures->matches($this->delivery(WebhookDelivery::SCHEME_GITHUB, ['X-Hub-Signature-256' => 'sha256=' . $sig]), json_encode(['a' => 'second'])), 'only Tempo reads a JSON object as several secrets');
	}
}

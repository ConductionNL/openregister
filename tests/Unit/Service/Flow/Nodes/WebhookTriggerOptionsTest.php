<?php

/**
 * Tests for WebhookTriggerOptions: the delivery-id rule and the GET challenge.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-answers-a-get-challenge-and-reads-its-delivery-id-where-the-caller-puts-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Flow\Nodes\WebhookTriggerOptions;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\WebhookTriggerOptions
 */
class WebhookTriggerOptionsTest extends TestCase {

	public function testTheDeliveryIdComesFromTheDeclaredPlace(): void {
		$headers = ['x-delivery-id' => 'D-default', 'x-request-id' => 'D-header'];
		$body    = ['event' => ['id' => 'D-body', 'count' => 7, 'flag' => true]];

		$this->assertSame('D-default', WebhookTriggerOptions::deliveryIdOf(config: [], call: ['headers' => $headers, 'body' => $body]));
		$this->assertSame('D-header', WebhookTriggerOptions::deliveryIdOf(config: ['deliveryId' => ['header' => 'X-Request-Id']], call: ['headers' => $headers, 'body' => $body]));
		$this->assertSame('D-body', WebhookTriggerOptions::deliveryIdOf(config: ['deliveryId' => '{"bodyPath": "event.id"}'], call: ['headers' => $headers, 'body' => $body]));
		$this->assertSame('7', WebhookTriggerOptions::deliveryIdOf(config: ['deliveryId' => ['bodyPath' => 'event.count']], call: ['headers' => $headers, 'body' => $body]));
		$this->assertSame('', WebhookTriggerOptions::deliveryIdOf(config: ['deliveryId' => ['bodyPath' => 'event.flag']], call: ['headers' => $headers, 'body' => $body]));
		$this->assertSame('', WebhookTriggerOptions::deliveryIdOf(config: ['deliveryId' => ['bodyPath' => 'event']], call: ['headers' => $headers, 'body' => $body]));
		$this->assertSame('', WebhookTriggerOptions::deliveryIdOf(config: ['deliveryId' => ['bodyPath' => 'missing.id']], call: ['headers' => $headers, 'body' => $body]));
	}//end testTheDeliveryIdComesFromTheDeclaredPlace()

	public function testAChallengeIsAnsweredOnlyWhenDeclaredAndMatching(): void {
		$declared = ['challenge' => ['queryParam' => 'randomString']];

		$this->assertSame('abc123', WebhookTriggerOptions::challengeAnswer(config: $declared, query: ['randomString' => 'abc123']));
		$this->assertNull(WebhookTriggerOptions::challengeAnswer(config: [], query: ['randomString' => 'abc123']));
		$this->assertNull(WebhookTriggerOptions::challengeAnswer(config: $declared, query: ['other' => 'abc123']));
		$this->assertNull(WebhookTriggerOptions::challengeAnswer(config: $declared, query: ['randomString' => '<script>']));
		$this->assertNull(WebhookTriggerOptions::challengeAnswer(config: $declared, query: ['randomString' => ['a']]));
		$this->assertNull(WebhookTriggerOptions::challengeAnswer(config: $declared, query: ['randomString' => str_repeat('a', 600)]));

		$digits = ['challenge' => '{"queryParam": "c", "pattern": "[0-9]{4}"}'];
		$this->assertSame('1234', WebhookTriggerOptions::challengeAnswer(config: $digits, query: ['c' => '1234']));
		$this->assertNull(WebhookTriggerOptions::challengeAnswer(config: $digits, query: ['c' => '12345']));
		$this->assertNull(WebhookTriggerOptions::challengeAnswer(config: $digits, query: ['c' => "1234\n"]));
	}//end testAChallengeIsAnsweredOnlyWhenDeclaredAndMatching()

	public function testAWellFormedConfigPasses(): void {
		WebhookTriggerOptions::check(config: []);
		WebhookTriggerOptions::check(config: ['deliveryId' => ['header' => 'X-Id'], 'challenge' => ['queryParam' => 'c', 'pattern' => 'a#b']]);
		$this->addToAssertionCount(2);
	}//end testAWellFormedConfigPasses()

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function malformedOptions(): array {
		return [
			'delivery id names both' => [['deliveryId' => ['header' => 'X-Id', 'bodyPath' => 'id']]],
			'delivery id names neither' => [['deliveryId' => ['other' => 'x']]],
			'delivery id is a list' => [['deliveryId' => ['X-Id']]],
			'delivery id is not JSON' => [['deliveryId' => 'X-Id']],
			'challenge without parameter' => [['challenge' => ['pattern' => '[a-z]+']]],
			'challenge with a broken pattern' => [['challenge' => ['queryParam' => 'c', 'pattern' => '[a-z']]],
		];
	}//end malformedOptions()

	/**
	 * @dataProvider malformedOptions
	 *
	 * @param array<string, mixed> $config The trigger config.
	 */
	public function testAMalformedOptionIsRefused(array $config): void {
		$this->expectException(InvalidArgumentException::class);
		WebhookTriggerOptions::check(config: $config);
	}//end testAMalformedOptionIsRefused()
}//end class

<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Consumer;

use OCA\OpenRegister\Db\Consumer;
use OCA\OpenRegister\Service\Consumer\ConsumerSecretMask;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Consumer\ConsumerSecretMask::class)]
#[UsesClass(\OCA\OpenRegister\Db\Consumer::class)]
class ConsumerSecretMaskTest extends TestCase {
	private function consumer(array $configuration): Consumer {
		$consumer = new Consumer();
		$consumer->setAuthorizationConfiguration($configuration);
		return $consumer;
	}

	public function testAnHmacSecretIsMasked(): void {
		$masked = (new ConsumerSecretMask())->masked(
			consumer: $this->consumer(['algorithm' => 'HS256', 'publicKey' => 'shared-secret'])
		);

		$this->assertSame(ConsumerSecretMask::MASK, $masked['authorizationConfiguration']['publicKey']);
		$this->assertSame('HS256', $masked['authorizationConfiguration']['algorithm']);
	}

	public function testEverySecretKeyIsMasked(): void {
		$masked = (new ConsumerSecretMask())->masked(
			consumer: $this->consumer(['apiKey' => 'k', 'secret' => 's', 'client_secret' => 'c', 'password' => 'p', 'private_key' => 'x', 'token' => 't'])
		);

		foreach (['apiKey', 'secret', 'client_secret', 'password', 'private_key', 'token'] as $key) {
			$this->assertSame(ConsumerSecretMask::MASK, $masked['authorizationConfiguration'][$key], $key);
		}
	}

	public function testAnRsaPublicKeyStaysReadable(): void {
		$masked = (new ConsumerSecretMask())->masked(
			consumer: $this->consumer(['algorithm' => 'RS256', 'publicKey' => 'PEM', 'secret' => 's'])
		);

		$this->assertSame('PEM', $masked['authorizationConfiguration']['publicKey']);
		$this->assertSame(ConsumerSecretMask::MASK, $masked['authorizationConfiguration']['secret']);
	}

	public function testEmptyValuesAndOtherKeysAreLeftAlone(): void {
		$masked = (new ConsumerSecretMask())->masked(
			consumer: $this->consumer(['publicKey' => '', 'grant' => ['verbs' => ['read']]])
		);

		$this->assertSame('', $masked['authorizationConfiguration']['publicKey']);
		$this->assertSame(['verbs' => ['read']], $masked['authorizationConfiguration']['grant']);
	}

	public function testMaskingDoesNotChangeTheEntity(): void {
		$consumer = $this->consumer(['publicKey' => 'shared-secret']);

		(new ConsumerSecretMask())->masked(consumer: $consumer);

		$this->assertSame('shared-secret', $consumer->getAuthorizationConfiguration()['publicKey']);
	}

	public function testCarriesMask(): void {
		$this->assertTrue((new ConsumerSecretMask())->carriesMask(configuration: ['apiKey' => ConsumerSecretMask::MASK]));
		$this->assertFalse((new ConsumerSecretMask())->carriesMask(configuration: ['apiKey' => 'new']));
		$this->assertFalse((new ConsumerSecretMask())->carriesMask(configuration: ['name' => ConsumerSecretMask::MASK]));
	}

	public function testRestoredPutsTheStoredSecretBackAndKeepsANewOne(): void {
		$restored = (new ConsumerSecretMask())->restored(
			submitted: ['publicKey' => ConsumerSecretMask::MASK, 'apiKey' => 'new-key', 'algorithm' => 'HS512'],
			stored: ['publicKey' => 'stored-secret', 'apiKey' => 'old-key', 'algorithm' => 'HS256']
		);

		$this->assertSame(['publicKey' => 'stored-secret', 'apiKey' => 'new-key', 'algorithm' => 'HS512'], $restored);
	}

	public function testAMaskWithNothingStoredIsNeverSaved(): void {
		$restored = (new ConsumerSecretMask())->restored(
			submitted: ['secret' => ConsumerSecretMask::MASK, 'algorithm' => 'HS256'],
			stored: []
		);

		$this->assertSame(['algorithm' => 'HS256'], $restored);
	}

	public function testAConsumerWithoutAConfigurationIsReturnedAsSerialised(): void {
		$consumer = new Consumer();
		$consumer->setAuthorizationConfiguration(null);

		$masked = (new ConsumerSecretMask())->masked(consumer: $consumer);

		$this->assertNull($masked['authorizationConfiguration']);
		$this->assertSame($consumer->jsonSerialize(), $masked);
	}
}

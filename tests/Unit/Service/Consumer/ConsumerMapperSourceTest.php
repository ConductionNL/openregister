<?php

declare(strict_types=1);

/**
 * OpenRegister's own consumers as a consumer source: found by issuer name, or by an api key compared in constant time.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Consumer
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 *
 * @spec openspec/changes/authorization-service-public-hardened/specs/auth-system/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Consumer;

use OCA\OpenRegister\Db\Consumer;
use OCA\OpenRegister\Db\ConsumerMapperInterface;
use OCA\OpenRegister\Service\Consumer\ConsumerAuthorization;
use OCA\OpenRegister\Service\Consumer\ConsumerIdentity;
use OCA\OpenRegister\Service\Consumer\ConsumerMapperSource;
use OCA\OpenRegister\Service\Consumer\ResolvedConsumer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConsumerMapperSource::class)]
#[UsesClass(ResolvedConsumer::class)]
#[UsesClass(ConsumerIdentity::class)]
#[UsesClass(ConsumerAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Db\Consumer::class)]
final class ConsumerMapperSourceTest extends TestCase {

	private function consumer(string $name, ?string $type, array $configuration = [], ?string $userId = 'svc-user'): Consumer {
		$consumer = new Consumer();
		$consumer->setUuid('uuid-' . $name);
		$consumer->setName($name);
		$consumer->setAuthorizationType($type);
		$consumer->setAuthorizationConfiguration($configuration);
		$consumer->setUserId($userId);
		return $consumer;
	}

	private function source(array $all, ?array &$filtersSeen = null): ConsumerMapperSource {
		$mapper = $this->createMock(ConsumerMapperInterface::class);
		$mapper->method('findAll')->willReturnCallback(
			static function (?int $limit = null, ?int $offset = null, ?array $filters = []) use ($all, &$filtersSeen): array {
				$filtersSeen = $filters;
				if (isset($filters['name']) === true) {
					return array_values(array_filter($all, static fn (Consumer $c): bool => $c->getName() === $filters['name']));
				}

				return $all;
			}
		);
		return new ConsumerMapperSource($mapper);
	}

	public function testAnIssuerIsFoundByTheConsumersNameAndResolvedWithItsAuthorization(): void {
		$jwt     = $this->consumer('portal', 'jwt', ['algorithm' => 'HS256']);
		$filters = null;

		$found = $this->source([$jwt], $filters)->findByIssuer(issuer: 'portal');

		$this->assertSame(['name' => 'portal'], $filters);
		$this->assertSame(
			['openregister', 'uuid-portal', 'portal', 'svc-user', 'jwt', ['algorithm' => 'HS256']],
			[$found->source, $found->uuid, $found->name, $found->userId, $found->authorizationType, $found->configuration]
		);
	}

	public function testAnUnknownIssuerIsNull(): void {
		$this->assertNull($this->source([])->findByIssuer(issuer: 'nobody'));
	}

	public function testAnApiKeyFindsTheConsumerThatHoldsIt(): void {
		$source = $this->source([
			$this->consumer('jwt-one', 'jwt', ['apiKey' => 'secret-1']),
			$this->consumer('key-one', 'apiKey', ['apiKey' => 'secret-1']),
			$this->consumer('key-two', 'APIKEY', ['apiKey' => 'secret-2']),
		]);

		$this->assertSame('key-one', $source->findByApiKey(apiKey: 'secret-1')?->name);
		$this->assertSame('key-two', $source->findByApiKey(apiKey: 'secret-2')?->name);
	}

	public function testAWrongMissingOrEmptyKeyFindsNobody(): void {
		$source = $this->source([
			$this->consumer('key-one', 'apiKey', ['apiKey' => 'secret-1']),
			$this->consumer('no-key', 'apiKey', []),
			$this->consumer('empty-key', 'apiKey', ['apiKey' => '']),
			$this->consumer('array-key', 'apiKey', ['apiKey' => ['secret-1']]),
		]);

		$this->assertNull($source->findByApiKey(apiKey: 'secret-9'));
		$this->assertNull($source->findByApiKey(apiKey: 'secret-'));
		$this->assertNull($source->findByApiKey(apiKey: ''));
	}

	public function testAnEmptyKeyIsRefusedBeforeAnyConsumerIsRead(): void {
		$mapper = $this->createMock(ConsumerMapperInterface::class);
		$mapper->expects($this->never())->method('findAll');

		$this->assertNull((new ConsumerMapperSource($mapper))->findByApiKey(apiKey: ''));
	}
}

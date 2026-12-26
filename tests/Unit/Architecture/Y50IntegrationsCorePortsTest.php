<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Exception\TokenRateLimitExceededException;
use OCA\OpenRegister\Kernel\Contracts\Core\ConsumerGrantBinderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Mcp\Command\ContextChatReindexCommand;
use OCA\OpenRegister\Service\AuthorizationService;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrantSource;
use OCP\ICacheFactory;
use OCP\IMemcache;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * The Integrations callers of Core reach it through lib/Kernel/Contracts/Core/ (Y50).
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class Y50IntegrationsCorePortsTest extends TestCase {

	public function testTheReindexCommandTakesTheKernelCatalogPort(): void {
		$this->assertSame(RegisterSchemaCatalogInterface::class, $this->parameterType(ContextChatReindexCommand::class, 'catalog'));
		$this->assertTrue(is_subclass_of(SchemaCatalogInterface::class, RegisterSchemaCatalogInterface::class));
	}//end testTheReindexCommandTakesTheKernelCatalogPort()

	public function testTheAuthorizationServiceBindsGrantsThroughTheKernelPort(): void {
		$this->assertSame(ConsumerGrantBinderInterface::class, $this->parameterType(AuthorizationService::class, 'tokenGrantSource'));
		$this->assertTrue(is_subclass_of(TokenGrantSource::class, ConsumerGrantBinderInterface::class));
	}//end testTheAuthorizationServiceBindsGrantsThroughTheKernelPort()

	public function testThePortResolvesToTheSharedGrantSource(): void {
		$bindings = $this->bindings();
		$this->assertSame(TokenGrantSource::class, ($bindings[ConsumerGrantBinderInterface::class] ?? null));
	}//end testThePortResolvesToTheSharedGrantSource()

	public function testTheBoundGrantIsCountedAgainstItsOwnLimit(): void {
		$counts = [];
		$cache = $this->createMock(IMemcache::class);
		$cache->method('inc')->willReturnCallback(
			static function (string $key) use (&$counts): int {
				$counts[$key] = (($counts[$key] ?? 0) + 1);
				return $counts[$key];
			}
		);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($cache);

		$source = new TokenGrantSource();
		$grant  = $source->bindFromConsumer(
			storedAuthorization: [TokenGrant::KEY => ['verbs' => ['read'], 'rateLimit' => 1]],
			tokenId: 'tok-1'
		);
		$this->assertSame($grant, $source->current());

		$source->refuseOverBoundGrantLimit(cacheFactory: $factory, now: 1_800_000_015);
		$this->expectException(TokenRateLimitExceededException::class);
		$source->refuseOverBoundGrantLimit(cacheFactory: $factory, now: 1_800_000_015);
	}//end testTheBoundGrantIsCountedAgainstItsOwnLimit()

	public function testNoGrantNarrowsNothing(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->expects($this->never())->method('isAvailable');

		$source = new TokenGrantSource();
		$this->assertNull($source->bindFromConsumer(storedAuthorization: null, tokenId: 'tok-2'));
		$source->refuseOverBoundGrantLimit(cacheFactory: $factory, now: 100);
	}//end testNoGrantNarrowsNothing()

	/**
	 * @return array<string, string>
	 */
	private function bindings(): array {
		foreach ((new \ReflectionClass(CoreServiceBindings::class))->getReflectionConstants() as $constant) {
			$value = $constant->getValue();
			if ($constant instanceof ReflectionClassConstant && is_array($value) === true && isset($value[ConsumerGrantBinderInterface::class]) === true) {
				return $value;
			}
		}

		return [];
	}//end bindings()

	private function parameterType(string $class, string $name, string $method='__construct'): string {
		foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
			if ($parameter->getName() === $name) {
				$type = $parameter->getType();
				$this->assertInstanceOf(ReflectionNamedType::class, $type);
				return $type->getName();
			}
		}

		$this->fail($class . '::' . $method . ' has no parameter $' . $name);
	}//end parameterType()
}//end class

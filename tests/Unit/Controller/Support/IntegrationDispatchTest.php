<?php

/**
 * Unit test for IntegrationDispatch.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\IntegrationDispatch;
use OCA\OpenRegister\Exception\NotImplementedException;
use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Service\Integration\IdempotencyConflictException;
use OCA\OpenRegister\Kernel\Contracts\Integrations\IntegrationCatalogueInterface;
use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A provider call for the object integrations controller, and the answer to each outcome.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\IntegrationDispatch::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotImplementedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ProviderUnavailableException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\IdempotencyConflictException::class)]
class IntegrationDispatchTest extends TestCase {

	/**
	 * The integration registry.
	 *
	 * @var IntegrationCatalogueInterface&MockObject
	 */
	private IntegrationCatalogueInterface&MockObject $registry;

	/**
	 * The log.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The dispatch under test.
	 *
	 * @var IntegrationDispatch
	 */
	private IntegrationDispatch $dispatch;

	/**
	 * The registered provider.
	 *
	 * @var IntegrationProvider&MockObject
	 */
	private IntegrationProvider&MockObject $provider;

	protected function setUp(): void {
		$this->registry = $this->createMock(IntegrationCatalogueInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->provider = $this->createMock(IntegrationProvider::class);
		$this->registry->method('get')->willReturnMap([['mail', $this->provider], ['nope', null]]);
		$this->registry->method('listIds')->willReturn(['talk', 'mail']);
		$this->dispatch = new IntegrationDispatch($this->registry, $this->logger);
	}

	private function failingWith(\Throwable $failure): callable {
		return static function () use ($failure): never {
			throw $failure;
		};
	}

	public function testTheProviderIsPassedToTheCallbackAndItsBodyAnsweredWith200(): void {
		$response = $this->dispatch->dispatch('mail', fn (IntegrationProvider $p): array => ['same' => $p === $this->provider]);
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['same' => true], $response->getData());
	}

	public function testAnUnknownIntegrationIs404AndNamesTheRegisteredOnesSorted(): void {
		$response = $this->dispatch->dispatch('nope', fn (): array => []);
		$this->assertSame(404, $response->getStatus());
		$this->assertSame("Integration 'nope' is not registered. Registered: mail, talk", $response->getData()['message']);
	}

	public function testAnUnknownIntegrationWithNoneRegisteredSaysSo(): void {
		$registry = $this->createMock(IntegrationCatalogueInterface::class);
		$registry->method('listIds')->willReturn([]);
		$response = (new IntegrationDispatch($registry, $this->logger))->dispatchDelete('nope', fn (): null => null);
		$this->assertSame(404, $response->getStatus());
		$this->assertStringEndsWith('(no providers registered)', $response->getData()['message']);
	}

	public function testAnInvalidArgumentIs400(): void {
		$response = $this->dispatch->dispatch('mail', $this->failingWith(new \InvalidArgumentException('bad field')));
		$this->assertSame([400, ['message' => 'bad field']], [$response->getStatus(), $response->getData()]);
	}

	public function testAnIdempotencyConflictIs409(): void {
		$response = $this->dispatch->dispatch('mail', $this->failingWith(new IdempotencyConflictException('replayed')));
		$this->assertSame([409, ['message' => 'replayed']], [$response->getStatus(), $response->getData()]);
	}

	public function testAnOperationTheRegisteredProviderLacksIs501(): void {
		$response = $this->dispatch->dispatch('mail', $this->failingWith(new NotImplementedException('no search')));
		$this->assertSame(501, $response->getStatus());
		$this->assertSame(501, $response->getData()['code']);
	}

	public function testAnUnavailableProviderIs503WithItsCause(): void {
		$response = $this->dispatch->dispatch('mail', $this->failingWith(new ProviderUnavailableException('down', 'timeout')));
		$this->assertSame(503, $response->getStatus());
		$this->assertSame(['message' => 'down', 'code' => 503, 'details' => ['cause' => 'timeout']], $response->getData());
	}

	public function testAProviderRefusalIs403WithItsCause(): void {
		$response = $this->dispatch->dispatch('mail', $this->failingWith(new ProviderUnavailableException('no rights on that page', ProviderUnavailableException::CAUSE_PROVIDER_AUTH)));
		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['message' => 'no rights on that page', 'code' => 403, 'details' => ['cause' => 'provider-auth']], $response->getData());
	}

	public function testANotFoundFailureIs404(): void {
		$response = $this->dispatch->dispatch('mail', $this->failingWith(new \RuntimeException('gone', 404)));
		$this->assertSame([404, ['message' => 'gone']], [$response->getStatus(), $response->getData()]);
	}

	public function testAnyOtherFailureIsLoggedAndAnsweredWithAGeneric500(): void {
		$this->logger->expects($this->once())->method('error')
			->with('[ObjectIntegrationsController] dispatch failed for mail', $this->anything());
		$response = $this->dispatch->dispatch('mail', $this->failingWith(new \RuntimeException('secret detail')));
		$this->assertSame([500, ['message' => 'Integration call failed']], [$response->getStatus(), $response->getData()]);
	}

	public function testADeleteIs204WithoutABody(): void {
		$called   = false;
		$response = $this->dispatch->dispatchDelete('mail', function () use (&$called): void {
			$called = true;
		});
		$this->assertTrue($called);
		$this->assertSame(204, $response->getStatus());
		$this->assertNull($response->getData());
	}

	public function testAFailedDeleteIsAnsweredLikeAnyFailure(): void {
		$response = $this->dispatch->dispatchDelete('mail', $this->failingWith(new ProviderUnavailableException('down', 'dns')));
		$this->assertSame(503, $response->getStatus());
	}
}

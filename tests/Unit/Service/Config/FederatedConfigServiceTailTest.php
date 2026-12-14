<?php

/**
 * Tail tests for FederatedConfigService: a type without a discovery topic.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\BrokeredPublishTarget;
use OCA\OpenRegister\Service\Config\BundleSigner;
use OCA\OpenRegister\Service\Config\ConfigPublishRequest;
use OCA\OpenRegister\Service\Config\ConfigPublishTarget;
use OCA\OpenRegister\Service\Config\FederatedConfigService;
use OCA\OpenRegister\Service\Config\FederatedConfigTransport;
use OCA\OpenRegister\Service\Config\IShareableConfigType;
use OCA\OpenRegister\Service\Config\ShareableConfigTypeRegistry;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A blank topic leaves the repository's topics untouched: neither read nor written.
 */
#[UsesClass(\OCA\OpenRegister\Service\Config\GitHubApiCall::class)]
#[CoversClass(FederatedConfigService::class)]
#[UsesClass(ConfigPublishTarget::class)]
#[UsesClass(BrokeredPublishTarget::class)]
#[UsesClass(ConfigPublishRequest::class)]
#[UsesClass(FederatedConfigTransport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\BrokerIdentity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Config\FederatedConfigRuntime::class)]
final class FederatedConfigServiceTailTest extends TestCase {

	/**
	 * Publishing a type whose topic is only whitespace makes no topics call.
	 *
	 * @return void
	 */
	public function testABlankTopicIsNotWritten(): void {
		$calls = [];
		$broker = $this->createMock(CredentialBrokerService::class);
		$broker->method('request')->willReturnCallback(
			static function (string $credentialId, string $appId, string $method, string $path) use (&$calls): array {
				$calls[] = $method.' '.$path;
				return $path === '/repos/o/r' ? ['status' => 200, 'body' => '{}'] : ['status' => 201, 'body' => '{}'];
			}
		);
		$signer = $this->createMock(BundleSigner::class);
		$signer->method('sign')->willReturnArgument(0);
		$type = new class implements IShareableConfigType {
			public function getId(): string {
				return 'demo.type';
			}

			public function getDisplayName(): string {
				return 'Demo';
			}

			public function getTopic(): string {
				return '   ';
			}

			public function serialise(array $selection): array {
				return ['type' => 'demo.type'];
			}

			public function deserialise(array $bundle): array {
				return [];
			}
		};
		$registry = $this->createMock(ShareableConfigTypeRegistry::class);
		$registry->method('get')->willReturn($type);

		(new FederatedConfigService(
			new FederatedConfigTransport($broker, $signer, $this->createMock(IClientService::class)),
			$registry,
			new \OCA\OpenRegister\Service\Config\FederatedConfigRuntime($this->createMock(IAppConfig::class), $this->createMock(LoggerInterface::class))
		))->publish('demo.type', ['x' => 1], new ConfigPublishTarget('o/r', 'set.json'), 'cred-1');

		$this->assertNotSame([], $calls);
		$this->assertSame([], array_values(array_filter($calls, static fn (string $call): bool => str_ends_with($call, '/topics'))));
	}//end testABlankTopicIsNotWritten()
}//end class

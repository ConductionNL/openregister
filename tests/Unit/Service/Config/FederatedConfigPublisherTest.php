<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\BrokeredPublishTarget;
use OCA\OpenRegister\Service\Config\BrokerIdentity;
use OCA\OpenRegister\Service\Config\BundleSigner;
use OCA\OpenRegister\Service\Config\ConfigPublishRequest;
use OCA\OpenRegister\Service\Config\ConfigPublishTarget;
use OCA\OpenRegister\Service\Config\FederatedConfigPublisher;
use OCA\OpenRegister\Service\Config\FederatedConfigTransport;
use OCA\OpenRegister\Service\Config\IShareableConfigType;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCP\Http\Client\IClientService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Publishing one signed bundle through the broker.
 */
class FederatedConfigPublisherTest extends TestCase {

	/**
	 * Every broker call made, as `METHOD path` => body.
	 *
	 * @var array<string, string>
	 */
	private array $calls = [];

	/**
	 * A bundle is signed, written to the target path on its branch, and the answer names where.
	 *
	 * @return void
	 */
	public function testABundleIsSignedAndWrittenToItsPath(): void {
		$result = $this->publisher(putStatus: 201)->publishBundle(type: $this->type(), request: $this->request());

		$this->assertSame(
			['published' => true, 'repo' => 'acme/configs', 'path' => '/demo.json', 'topic' => 'demo-topic', 'status' => 201],
			$result
		);
		$body = json_decode($this->calls['PUT /repos/acme/configs/contents/demo.json'], true);
		$this->assertSame('Publish demo.type configuration', $body['message']);
		$this->assertSame('release', $body['branch']);
		$this->assertSame(['type' => 'demo.type', 'signed' => true], json_decode(base64_decode($body['content']), true));
	}//end testABundleIsSignedAndWrittenToItsPath()

	/**
	 * A write GitHub refuses is an error naming its status.
	 *
	 * @return void
	 */
	public function testARefusedWriteThrows(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('GitHub publish failed (422).');

		$this->publisher(putStatus: 422)->publishBundle(type: $this->type(), request: $this->request());
	}//end testARefusedWriteThrows()

	/**
	 * The publisher, with a broker that answers the contents write with the given status.
	 *
	 * @param int $putStatus The status of the contents write.
	 *
	 * @return FederatedConfigPublisher
	 */
	private function publisher(int $putStatus): FederatedConfigPublisher {
		$broker = $this->createMock(CredentialBrokerService::class);
		$broker->method('request')->willReturnCallback(
			function (string $credentialId, string $appId, string $method, string $path, array $headers = [], ?string $body = null) use ($putStatus): array {
				$this->calls[$method . ' ' . $path] = (string)$body;
				if ($method === 'PUT' && str_contains($path, '/contents/') === true) {
					return ['status' => $putStatus, 'body' => '{}'];
				}

				return ['status' => 200, 'body' => '{}'];
			}
		);
		$signer = $this->createMock(BundleSigner::class);
		$signer->method('sign')->willReturnCallback(static fn (array $bundle): array => $bundle + ['signed' => true]);

		return new FederatedConfigPublisher(
			transport: new FederatedConfigTransport($broker, $signer, $this->createMock(IClientService::class)),
			logger: new NullLogger()
		);
	}//end publisher()

	/**
	 * A request to publish `demo.type` to acme/configs on the release branch.
	 *
	 * @return ConfigPublishRequest
	 */
	private function request(): ConfigPublishRequest {
		return new ConfigPublishRequest(
			typeId: 'demo.type',
			selection: ['x' => 1],
			destination: new BrokeredPublishTarget(
				new ConfigPublishTarget(repo: 'acme/configs', path: '/demo.json', branch: 'release'),
				'cred-1',
				BrokerIdentity::of()
			)
		);
	}//end request()

	/**
	 * A shareable type whose discovery topic is `demo-topic`.
	 *
	 * @return IShareableConfigType
	 */
	private function type(): IShareableConfigType {
		return new class implements IShareableConfigType {
			public function getId(): string {
				return 'demo.type';
			}

			public function getDisplayName(): string {
				return 'Demo';
			}

			public function getTopic(): string {
				return 'demo-topic';
			}

			public function serialise(array $selection): array {
				return ['type' => 'demo.type'];
			}

			public function deserialise(array $bundle): array {
				return [];
			}
		};
	}//end type()
}//end class

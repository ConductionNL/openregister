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

use OCA\OpenRegister\Service\Config\BrokerIdentity;
use OCA\OpenRegister\Service\Config\BundleSigner;
use OCA\OpenRegister\Service\Config\FederatedConfigFetcher;
use OCA\OpenRegister\Service\Config\FederatedConfigRuntime;
use OCA\OpenRegister\Service\Config\FederatedConfigTransport;
use OCA\OpenRegister\Service\Config\GitHubDiscovery;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Reading one published bundle back through the broker.
 */
class FederatedConfigFetcherTest extends TestCase {

	/**
	 * The path of every brokered GET, with the app it named.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $calls = [];

	/**
	 * A bundle is read from the contents API on the trimmed path and decoded.
	 *
	 * @return void
	 */
	public function testABundleIsReadAndDecoded(): void {
		$body = (string)json_encode(['content' => base64_encode('{"type":"demo.type"}')]);

		$bundle = $this->fetcher(body: $body)->bundle(
			repo: ' acme/demo ',
			path: ' /bundle.json',
			credentialId: 'cred-1',
			identity: BrokerIdentity::of(appId: 'hermiq')
		);

		$this->assertSame(['type' => 'demo.type'], $bundle);
		$this->assertSame([['GET /repos/acme/demo/contents/bundle.json', 'hermiq']], $this->calls);
	}//end testABundleIsReadAndDecoded()

	/**
	 * A fetch without a repo or a path is refused before any call.
	 *
	 * @return void
	 */
	public function testAFetchNeedsARepoAndAPath(): void {
		try {
			$this->fetcher(body: '')->bundle(repo: 'acme/demo', path: ' ', credentialId: 'cred-1', identity: BrokerIdentity::of());
			$this->fail('An empty path must be refused.');
		} catch (RuntimeException $e) {
			$this->assertSame('Fetching a bundle needs a repo and a path.', $e->getMessage());
		}

		$this->assertSame([], $this->calls);
	}//end testAFetchNeedsARepoAndAPath()

	/**
	 * An answer without content, or with content that is not base64 JSON, names what is wrong.
	 *
	 * @return void
	 */
	public function testABadAnswerNamesWhatIsWrong(): void {
		$cases = [
			'{"message":"Not Found"}' => 'No bundle at',
			'{"content":"%%%"}' => 'is not valid base64',
			(string)json_encode(['content' => base64_encode('not json')]) => 'is not valid JSON',
		];
		foreach ($cases as $body => $message) {
			try {
				$this->fetcher(body: $body)->bundle(repo: 'acme/demo', path: 'b.json', credentialId: 'cred-1', identity: BrokerIdentity::of());
				$this->fail('Expected a refusal for ' . $body);
			} catch (RuntimeException $e) {
				$this->assertStringContainsString($message, $e->getMessage());
			}
		}
	}//end testABadAnswerNamesWhatIsWrong()

	/**
	 * The fetcher, over a broker that answers every GET with the given body.
	 *
	 * @param string $body The body of the contents answer.
	 *
	 * @return FederatedConfigFetcher
	 */
	private function fetcher(string $body): FederatedConfigFetcher {
		$broker = $this->createMock(CredentialBrokerService::class);
		$broker->method('request')->willReturnCallback(
			function (string $credentialId, string $appId, string $method, string $path) use ($body): array {
				$this->calls[] = [$method . ' ' . $path, $appId];
				return ['status' => 200, 'body' => $body];
			}
		);
		$transport = new FederatedConfigTransport($broker, $this->createMock(BundleSigner::class), $this->createMock(IClientService::class));
		$runtime   = new FederatedConfigRuntime($this->createMock(IAppConfig::class), new NullLogger());

		return new FederatedConfigFetcher(
			transport: $transport,
			discovery: new GitHubDiscovery(transport: $transport, runtime: $runtime),
			runtime: $runtime
		);
	}//end fetcher()
}//end class

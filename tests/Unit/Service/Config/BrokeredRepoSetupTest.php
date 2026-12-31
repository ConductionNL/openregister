<?php

/**
 * BrokeredRepoSetup: making sure a publish repository exists and carries its topics.
 *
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
 * @spec exclude Unit test of the brokered GitHub repository setup.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerInterface;
use OCA\OpenRegister\Service\Config\BrokeredPublishTarget;
use OCA\OpenRegister\Service\Config\BrokeredRepoSetup;
use OCA\OpenRegister\Service\Config\BrokerIdentity;
use OCA\OpenRegister\Service\Config\BundleSigner;
use OCA\OpenRegister\Service\Config\ConfigPublishTarget;
use OCA\OpenRegister\Service\Config\FederatedConfigTransport;
use OCP\Http\Client\IClientService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * Tests for BrokeredRepoSetup.
 */
class BrokeredRepoSetupTest extends TestCase {

	/**
	 * The broker.
	 *
	 * @var CredentialBrokerInterface&MockObject
	 */
	private CredentialBrokerInterface&MockObject $broker;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The broker calls made: [method, path, body, appId, actingUser].
	 *
	 * @var array
	 */
	private array $calls = [];

	/**
	 * The answers per "METHOD path", or an exception to throw.
	 *
	 * @var array
	 */
	private array $answers = [];

	/**
	 * The unit under test.
	 *
	 * @var BrokeredRepoSetup
	 */
	private BrokeredRepoSetup $setup;

	/**
	 * Wire the setup over a broker that records calls and answers from $answers.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->broker = $this->createMock(CredentialBrokerInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->broker->method('request')->willReturnCallback(
			function (string $credentialId, string $appId, string $method, string $path, array $headers=[], ?string $body=null, ?string $actingUserId=null): array {
				$this->assertSame('cred-1', $credentialId);
				$this->assertSame('application/vnd.github+json', $headers['Accept']);
				$this->calls[] = [$method, $path, $body, $appId, $actingUserId];
				$answer = ($this->answers[$method . ' ' . $path] ?? ['status' => 404]);
				if ($answer instanceof \Throwable) {
					throw $answer;
				}
				return $answer;
			}
		);
		$signer = (new ReflectionClass(BundleSigner::class))->newInstanceWithoutConstructor();
		$this->setup = new BrokeredRepoSetup(
			transport: new FederatedConfigTransport(broker: $this->broker, signer: $signer, clientService: $this->createMock(IClientService::class)),
			logger: $this->logger
		);
	}

	/**
	 * A destination for this repo.
	 *
	 * @param string $repo     The owner/name repository.
	 * @param bool   $fallback Whether the user namespace is a fallback.
	 *
	 * @return BrokeredPublishTarget
	 */
	private function destination(string $repo='acme/configs', bool $fallback=true): BrokeredPublishTarget {
		$target = (new ConfigPublishTarget(repo: $repo, path: 'x.json', private: true))->withDescription('Configs');
		if ($fallback === false) {
			$target = $target->withoutUserNamespaceFallback();
		}
		return new BrokeredPublishTarget(target: $target, credentialId: 'cred-1', identity: BrokerIdentity::of(appId: 'myapp', actingUserId: 'alice'));
	}

	/**
	 * An existing repository is left alone, asked as the destination's app and user.
	 *
	 * @return void
	 */
	public function testAnExistingRepoIsLeftAlone(): void {
		$this->answers['GET /repos/acme/configs'] = ['status' => 200];
		$this->setup->ensureRepo($this->destination());
		$this->assertSame([['GET', '/repos/acme/configs', null, 'myapp', 'alice']], $this->calls);
	}

	/**
	 * A missing repository is created under the organisation first.
	 *
	 * @return void
	 */
	public function testAMissingRepoIsCreatedUnderTheOrg(): void {
		$this->answers['POST /orgs/acme/repos'] = ['status' => 201];
		$this->setup->ensureRepo($this->destination());
		$this->assertSame(['GET /repos/acme/configs', 'POST /orgs/acme/repos'], array_map(static fn (array $c): string => $c[0] . ' ' . $c[1], $this->calls));
		$this->assertSame(['name' => 'configs', 'private' => true, 'auto_init' => true, 'description' => 'Configs'], json_decode($this->calls[1][2], true));
	}

	/**
	 * When the organisation refuses, the user namespace is tried, unless that fallback is off.
	 *
	 * @return void
	 */
	public function testTheUserNamespaceFallback(): void {
		$this->answers['POST /orgs/acme/repos'] = new RuntimeException('403');
		$this->answers['POST /user/repos']      = ['status' => 201];
		$this->assertTrue($this->setup->createRepo($this->destination()));
		$this->calls = [];
		$this->assertFalse($this->setup->createRepo($this->destination(fallback: false)));
		$this->assertSame([['POST', '/orgs/acme/repos']], array_map(static fn (array $c): array => [$c[0], $c[1]], $this->calls));
	}

	/**
	 * A repository that can neither be found nor created is logged, not thrown.
	 *
	 * @return void
	 */
	public function testAnUnensurableRepoIsLogged(): void {
		$this->answers['GET /repos/acme/configs'] = new RuntimeException('down');
		$this->answers['POST /orgs/acme/repos']   = ['status' => 422];
		$this->answers['POST /user/repos']        = ['status' => 300];
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('could not ensure repo acme/configs exists'));
		$this->setup->ensureRepo($this->destination());
	}

	/**
	 * A repo name without an owner or name is skipped entirely.
	 *
	 * @return void
	 */
	public function testAnIncompleteRepoNameIsSkipped(): void {
		$this->setup->ensureRepo($this->destination('configs'));
		$this->setup->ensureRepo($this->destination('acme/'));
		$this->assertSame([], $this->calls);
	}

	/**
	 * Topics are merged with the existing ones, trimmed, de-duplicated and sorted.
	 *
	 * @return void
	 */
	public function testTopicsAreMergedWithTheExisting(): void {
		$this->answers['GET /repos/acme/configs/topics'] = ['status' => 200, 'body' => '{"names":["zaak"," beta","openregister"]}'];
		$this->answers['PUT /repos/acme/configs/topics'] = ['status' => 200];
		$this->setup->setTopics($this->destination(), [' openregister ', '', 'alpha']);
		$put = $this->calls[1];
		$this->assertSame(['PUT', '/repos/acme/configs/topics'], [$put[0], $put[1]]);
		$this->assertSame(['names' => ['alpha', 'beta', 'openregister', 'zaak']], json_decode($put[2], true));
	}

	/**
	 * Unreadable existing topics count as none; no topics means no call at all.
	 *
	 * @return void
	 */
	public function testUnreadableTopicsAndNoTopics(): void {
		$this->answers['GET /repos/acme/configs/topics'] = ['status' => 404, 'body' => '{"names":["old"]}'];
		$this->setup->setTopics($this->destination(), ['new']);
		$this->assertSame(['names' => ['new']], json_decode($this->calls[1][2], true));
		$this->calls = [];
		$this->setup->setTopics($this->destination(), [' ', '']);
		$this->assertSame([], $this->calls);
	}

	/**
	 * A failing topics write is logged with the repo, not thrown.
	 *
	 * @return void
	 */
	public function testATopicsFailureIsLogged(): void {
		$this->answers['GET /repos/acme/configs/topics'] = new RuntimeException('down');
		$this->answers['PUT /repos/acme/configs/topics'] = new RuntimeException('forbidden');
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('could not set topics on acme/configs: forbidden'));
		$this->setup->setTopics($this->destination(), ['x']);
	}
}

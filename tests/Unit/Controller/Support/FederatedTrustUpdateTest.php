<?php

/**
 * FederatedTrustUpdate: a trust change written, then logged and audited.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\FederatedConfigControllerServices;
use OCA\OpenRegister\Controller\Support\FederatedConfigPlatform;
use OCA\OpenRegister\Controller\Support\FederatedConfigSettings;
use OCA\OpenRegister\Controller\Support\FederatedConfigStores;
use OCA\OpenRegister\Controller\Support\FederatedTrustUpdate;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AuditSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsUpdateAuditInterface;
use OCA\OpenRegister\Service\Config\FederatedConfigAccessInterface;
use OCA\OpenRegister\Service\Config\FederatedConfigServiceInterface;
use OCA\OpenRegister\Service\Settings\SettingsAuditTrail;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A publisher key or one field is written; a real change is logged with its actor and audited.
 */
final class FederatedTrustUpdateTest extends TestCase {

	/**
	 * The trust store.
	 *
	 * @var FederatedConfigServiceInterface&MockObject
	 */
	private FederatedConfigServiceInterface&MockObject $service;

	/**
	 * The log.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The audit writer.
	 *
	 * @var SettingsUpdateAuditInterface&MockObject
	 */
	private SettingsUpdateAuditInterface&MockObject $auditor;

	/**
	 * Mocks for the trust store, the log and the audit writer.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = $this->createMock(FederatedConfigServiceInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->auditor = $this->createMock(SettingsUpdateAuditInterface::class);
	}//end setUp()

	/**
	 * An update over a request with these parameters.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return FederatedTrustUpdate The update.
	 */
	private function update(array $params): FederatedTrustUpdate {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default)
		);

		return new FederatedTrustUpdate(
			services: new FederatedConfigControllerServices(
				stores: new FederatedConfigStores(
					service: $this->service,
					access: $this->createMock(FederatedConfigAccessInterface::class)
				),
				platform: new FederatedConfigPlatform(
					settings: new FederatedConfigSettings(
						session: new ControllerSession(
					userSession: $this->createMock(IUserSession::class),
					groupManager: $this->createMock(IGroupManager::class),
					logger: $this->logger
				),
						config: $this->createMock(IConfig::class)
					),
					auditTrail: new SettingsAuditTrail(
					auditor: $this->auditor,
					registry: $this->createMock(AuditSettingsInterface::class)
				)
				)
			),
			request: $request
		);
	}//end update()

	/**
	 * A base64 Ed25519 public key is trusted.
	 *
	 * @return void
	 */
	public function testAPublisherKeyIsTrusted(): void {
		$key = base64_encode(str_repeat('k', SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES));
		$this->service->expects($this->once())->method('trustPublisherKey')->with($key);
		$this->service->expects($this->never())->method('setTrustValue');

		$this->assertNull($this->update(params: ['trustKey' => ' ' . $key . ' '])->apply());
	}//end testAPublisherKeyIsTrusted()

	/**
	 * A value that is not a publisher key is refused before anything is written.
	 *
	 * @return void
	 */
	public function testAnInvalidKeyIsRefused(): void {
		$this->service->expects($this->never())->method('trustPublisherKey');

		$response = $this->update(params: ['trustKey' => 'not-a-key,second'])->apply();

		$this->assertSame(400, $response?->getStatus());
		$this->assertSame(['error' => 'Invalid key'], $response->getData());
	}//end testAnInvalidKeyIsRefused()

	/**
	 * Without a field or key the update is a 400; a refused value is a 400 with its message.
	 *
	 * @return void
	 */
	public function testAFieldIsNeededAndARefusedValueIsABadRequest(): void {
		$this->assertSame(
			['error' => 'A trust update needs a field or a trustKey.'],
			$this->update(params: [])->apply()?->getData()
		);

		$this->service->method('setTrustValue')->willThrowException(new RuntimeException('unknown field'));
		$response = $this->update(params: ['field' => 'nonsense', 'value' => 'x'])->apply();

		$this->assertSame(400, $response?->getStatus());
		$this->assertSame(['error' => 'unknown field'], $response->getData());
	}//end testAFieldIsNeededAndARefusedValueIsABadRequest()

	/**
	 * One field is written with its value.
	 *
	 * @return void
	 */
	public function testAFieldIsWritten(): void {
		$this->service->expects($this->once())->method('setTrustValue')->with('sourceAllowlist', 'acme/*');

		$this->assertNull($this->update(params: ['field' => 'sourceAllowlist', 'value' => 'acme/*'])->apply());
	}//end testAFieldIsWritten()

	/**
	 * A real change is logged with the actor and the changed fields, and audited.
	 *
	 * @return void
	 */
	public function testAChangeIsLoggedAndAudited(): void {
		$before = ['sourceAllowlist' => '', 'trustedKeys' => 'k1'];
		$after  = ['sourceAllowlist' => 'acme/*', 'trustedKeys' => 'k1'];
		$this->service->method('getTrustConfig')->willReturn($after);
		$this->logger->expects($this->once())->method('info')->with(
			'[FederatedConfig] Trust configuration changed',
			['actor' => 'admin', 'changes' => ['sourceAllowlist' => ['old' => '', 'new' => 'acme/*']]]
		);
		$this->auditor->expects($this->once())->method('recordUpdate')
			->with('openregister.federated-config', $before, $after);

		$this->assertSame($after, $this->update(params: [])->record(before: $before, actor: 'admin'));
	}//end testAChangeIsLoggedAndAudited()

	/**
	 * No change writes no log line and no audit row.
	 *
	 * @return void
	 */
	public function testNoChangeIsNotRecorded(): void {
		$this->service->method('getTrustConfig')->willReturn(['trustedKeys' => 'k1']);
		$this->logger->expects($this->never())->method('info');
		$this->auditor->expects($this->never())->method('recordUpdate');

		$this->update(params: [])->record(before: ['trustedKeys' => 'k1'], actor: 'admin');
	}//end testNoChangeIsNotRecorded()

	/**
	 * A failed audit write is logged, and the change is still answered.
	 *
	 * @return void
	 */
	public function testAFailedAuditWriteIsLoggedNotThrown(): void {
		$this->service->method('getTrustConfig')->willReturn(['trustedKeys' => 'k2']);
		$this->auditor->method('recordUpdate')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error')
			->with('[FederatedConfig] Could not record a trust change on the audit trail: db down');

		$this->assertSame(['trustedKeys' => 'k2'], $this->update(params: [])->record(before: ['trustedKeys' => 'k1'], actor: 'admin'));
	}//end testAFailedAuditWriteIsLoggedNotThrown()
}//end class

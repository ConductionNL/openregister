<?php

/**
 * The admin gate on the federation trust configuration.
 *
 * `trust()` reads, and `setTrust()` writes, the list of publisher keys this
 * instance will accept configuration from. Appending a key there decides whose
 * published configuration this instance installs — it is the root of the
 * federation trust chain, not a preference.
 *
 * Both are admin-only by Nextcloud's default, with the body checking again.
 * Only the read, `trust()`, is `#[NoCSRFRequired]`; the write, `setTrust()`,
 * requires CSRF, so an API client sends the `OCS-APIRequest: true` header. #2342 removed a `#[NoAdminRequired]` that used to
 * contradict the body. The pair being right depends on BOTH halves staying
 * right, and the body half had no test.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\FederatedConfigController;
use OCA\OpenRegister\Service\Config\FederatedConfigAccess;
use OCA\OpenRegister\Service\Config\FederatedConfigService;
use OCA\OpenRegister\Service\Config\FederatedConfigTransport;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AuditSettingsInterface;
use OCA\OpenRegister\Service\Rbac\SettingsChangeAuditor;
use OCA\OpenRegister\Service\Settings\SettingsAuditTrail;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FederatedConfigControllerFactory;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Reading and writing the trust configuration is administrators only.
 */
#[CoversClass(\OCA\OpenRegister\Controller\FederatedConfigController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\FederatedConfigService::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederatedConfigControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\FederatedConfigTransport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\SettingsAuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\FederatedConfigRuntime::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class FederatedConfigControllerTrustGateTest extends TestCase {

	/**
	 * The federation engine, mocked.
	 *
	 * @var FederatedConfigService&MockObject
	 */
	private FederatedConfigService&MockObject $service;

	/**
	 * The request, mocked.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The session, mocked.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * The group manager, mocked.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

	/**
	 * The logger, mocked.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The settings-change auditor, mocked.
	 *
	 * @var SettingsChangeAuditor&MockObject
	 */
	private SettingsChangeAuditor&MockObject $auditor;

	/**
	 * Per-org publish/install gating, mocked.
	 *
	 * @var FederatedConfigAccess&MockObject
	 */
	private FederatedConfigAccess&MockObject $access;

	/**
	 * Build the controller over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->service = $this->createMock(FederatedConfigService::class);
		$this->request = $this->createMock(IRequest::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->auditor = $this->createMock(SettingsChangeAuditor::class);
		$this->access = $this->createMock(FederatedConfigAccess::class);

	}//end setUp()

	/**
	 * A controller whose caller is, or is not, an administrator.
	 *
	 * @param boolean $isAdmin Whether the caller is an administrator.
	 * @param boolean $hasUser Whether there is a session at all.
	 *
	 * @return FederatedConfigController The controller.
	 */
	private function controllerFor(bool $isAdmin, bool $hasUser = true): FederatedConfigController {
		$user = null;
		if ($hasUser === true) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('someone');
		}

		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn($isAdmin);

		return FederatedConfigControllerFactory::create(
			'openregister',
			$this->request,
			$this->service,
			$this->access,
			new \OCA\OpenRegister\Controller\Support\ControllerSession($this->userSession, $this->groupManager, $this->logger),
			$this->createMock(IConfig::class),
			new SettingsAuditTrail($this->auditor, $this->createMock(AuditSettingsInterface::class)));

	}//end controllerFor()

	/**
	 * A non-administrator cannot read the trust configuration — it names the
	 * allowlisted sources and the trusted publisher keys.
	 *
	 * @return void
	 */
	public function testANonAdminCannotReadTheTrustConfiguration(): void {
		$this->service->expects($this->never())->method('getTrustConfig');

		$this->assertSame(403, $this->controllerFor(isAdmin: false)->trust()->getStatus());

	}//end testANonAdminCannotReadTheTrustConfiguration()

	/**
	 * FAIL CLOSED. No session is not an administrator, and `isAdmin()` short
	 * circuits on the null before it can be asked about a uid that does not
	 * exist.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerCannotReadTheTrustConfiguration(): void {
		$this->service->expects($this->never())->method('getTrustConfig');

		$response = $this->controllerFor(isAdmin: true, hasUser: false)->trust();

		$this->assertSame(403, $response->getStatus());

	}//end testAnAnonymousCallerCannotReadTheTrustConfiguration()

	/**
	 * The positive control: an administrator gets the configuration, so the
	 * refusals above are not an endpoint that refuses everyone.
	 *
	 * @return void
	 */
	public function testAnAdminReadsTheTrustConfiguration(): void {
		$this->service->method('getTrustConfig')->willReturn(['sourceAllowlist' => ['ConductionNL']]);

		$response = $this->controllerFor(isAdmin: true)->trust();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['ConductionNL'], $response->getData()['sourceAllowlist']);

	}//end testAnAdminReadsTheTrustConfiguration()

	/**
	 * THE SHARP ONE. A non-administrator must not be able to append a publisher
	 * key — that is the decision about whose configuration this instance will
	 * accept. `trustPublisherKey` is asserted never to be reached, not merely
	 * that the status is 403.
	 *
	 * @return void
	 */
	public function testANonAdminCannotTrustAPublisherKey(): void {
		$this->service->expects($this->never())->method('trustPublisherKey');
		$this->service->expects($this->never())->method('setTrustValue');
		$this->request->method('getParam')->willReturn('an-attacker-supplied-public-key');

		$this->assertSame(403, $this->controllerFor(isAdmin: false)->setTrust()->getStatus());

	}//end testANonAdminCannotTrustAPublisherKey()

	/**
	 * An administrator supplying a key appends it, and the updated
	 * configuration comes back.
	 *
	 * @return void
	 */
	public function testAnAdminCanTrustAPublisherKey(): void {
		$this->service->expects($this->once())
			->method('trustPublisherKey')
			->with('AQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQE=');
		$this->service->method('getTrustConfig')->willReturn(['trustedKeys' => ['AQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQE=']]);
		$this->request->method('getParam')->willReturnCallback(
			static function (string $name, mixed $default = null) {
				if ($name === 'trustKey') {
					return 'AQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQE=';
				}

				return $default;
			}
		);

		$response = $this->controllerFor(isAdmin: true)->setTrust();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['AQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQE='], $response->getData()['trustedKeys']);

	}//end testAnAdminCanTrustAPublisherKey()

	/**
	 * A trustKey that is not a base64 Ed25519 public key is refused before anything is stored:
	 * free text, a wrong length, two keys joined by a comma, and non-canonical base64.
	 *
	 * @return void
	 */
	public function testAMalformedTrustKeyIsRefusedAndNothingIsStored(): void {
		$key = base64_encode(str_repeat("\x01", SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES));
		foreach (['not-a-key', base64_encode('short'), $key.','.$key, rtrim($key, '=')] as $value) {
			$service = $this->createMock(FederatedConfigService::class);
			$service->expects($this->never())->method('trustPublisherKey');
			$this->service = $service;
			$request = $this->createMock(IRequest::class);
			$request->method('getParam')->willReturnCallback(
				static fn (string $name, mixed $default = null): mixed => ($name === 'trustKey' ? $value : $default)
			);
			$this->request = $request;

			$response = $this->controllerFor(isAdmin: true)->setTrust();

			$this->assertSame(400, $response->getStatus(), $value);
			$this->assertSame(['error' => 'Invalid key'], $response->getData(), $value);
		}

	}//end testAMalformedTrustKeyIsRefusedAndNothingIsStored()

	/**
	 * An administrator supplying neither a key nor a field gets a 400 — the
	 * branch that stops an empty POST from silently reporting success.
	 *
	 * @return void
	 */
	public function testATrustUpdateNeedsAFieldOrAKey(): void {
		$this->service->expects($this->never())->method('trustPublisherKey');
		$this->service->expects($this->never())->method('setTrustValue');
		$this->request->method('getParam')->willReturn('');

		$this->assertSame(400, $this->controllerFor(isAdmin: true)->setTrust()->getStatus());

	}//end testATrustUpdateNeedsAFieldOrAKey()

	/**
	 * A field the service rejects is a 400 carrying the service's own message,
	 * not a 500.
	 *
	 * @return void
	 */
	public function testAnInvalidTrustFieldIsABadRequest(): void {
		$this->service->method('setTrustValue')->willThrowException(new \InvalidArgumentException('Unknown field: nope'));
		$this->request->method('getParam')->willReturnCallback(
			static function (string $name, mixed $default = null) {
				if ($name === 'field') {
					return 'nope';
				}

				return $default;
			}
		);

		$response = $this->controllerFor(isAdmin: true)->setTrust();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame('Unknown field: nope', $response->getData()['error']);

	}//end testAnInvalidTrustFieldIsABadRequest()

	/**
	 * The happy path for a field update.
	 *
	 * @return void
	 */
	public function testAnAdminCanSetATrustField(): void {
		$this->service->expects($this->once())
			->method('setTrustValue')
			->with('sourceAllowlist', 'ConductionNL');
		$this->service->method('getTrustConfig')->willReturn(['sourceAllowlist' => ['ConductionNL']]);
		$this->request->method('getParam')->willReturnCallback(
			static function (string $name, mixed $default = null) {
				if ($name === 'field') {
					return 'sourceAllowlist';
				}

				if ($name === 'value') {
					return 'ConductionNL';
				}

				return $default;
			}
		);

		$response = $this->controllerFor(isAdmin: true)->setTrust();

		$this->assertSame(200, $response->getStatus());

	}//end testAnAdminCanSetATrustField()

	/**
	 * A trust change is logged with the administrator who made it and each
	 * changed field's old and new value, and lands on the audit trail.
	 *
	 * @return void
	 */
	public function testATrustChangeIsRecordedWithActorOldAndNewValue(): void {
		$before = ['sourceAllowlist' => '', 'trustedKeys' => 'old-key'];
		$after  = ['sourceAllowlist' => '', 'trustedKeys' => 'old-key,AQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQE='];
		$this->service->method('getTrustConfig')->willReturnOnConsecutiveCalls($before, $after);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $name, mixed $default = null): mixed => ($name === 'trustKey' ? 'AQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQE=' : $default)
		);
		$this->logger->expects($this->once())->method('info')->with(
			$this->stringContains('Trust configuration changed'),
			['actor' => 'someone', 'changes' => ['trustedKeys' => ['old' => 'old-key', 'new' => 'old-key,AQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQE=']]]
		);
		$this->auditor->expects($this->once())->method('recordUpdate')
			->with('openregister.federated-config', $before, $after);

		$this->assertSame(200, $this->controllerFor(isAdmin: true)->setTrust()->getStatus());

	}//end testATrustChangeIsRecordedWithActorOldAndNewValue()

	/**
	 * An audit trail that cannot be written is logged, and the stored change still answers 200.
	 *
	 * @return void
	 */
	public function testAFailingAuditWriteIsLoggedNotReported(): void {
		$before = ['sourceAllowlist' => '', 'trustedKeys' => 'old-key'];
		$after  = ['sourceAllowlist' => '', 'trustedKeys' => 'old-key,AQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQE='];
		$this->service->method('getTrustConfig')->willReturnOnConsecutiveCalls($before, $after);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $name, mixed $default = null): mixed => ($name === 'trustKey' ? 'AQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQE=' : $default)
		);
		$this->auditor->method('recordUpdate')->willThrowException(new \RuntimeException('audit table gone'));
		$this->logger->expects($this->once())->method('error')->with(
			'[FederatedConfig] Could not record a trust change on the audit trail: audit table gone'
		);

		$this->assertSame(200, $this->controllerFor(isAdmin: true)->setTrust()->getStatus());

	}//end testAFailingAuditWriteIsLoggedNotReported()

	/**
	 * A refused trust change is logged with who tried it, and nothing is audited as changed.
	 *
	 * @return void
	 */
	public function testARefusedTrustChangeIsLogged(): void {
		$this->request->method('getParam')->willReturn('a-key');
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Refused a trust-configuration change'),
			['actor' => 'someone']
		);
		$this->auditor->expects($this->never())->method('recordUpdate');

		$this->assertSame(403, $this->controllerFor(isAdmin: false)->setTrust()->getStatus());

	}//end testARefusedTrustChangeIsLogged()

	/**
	 * An install refused because the caller is not in the install groups is logged with who tried it.
	 *
	 * @return void
	 */
	public function testARefusedInstallIsLogged(): void {
		$this->access->method('canInstall')->willReturn(false);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $name, mixed $default = null): mixed => ($name === 'type' ? 'demo.type' : $default)
		);
		$this->service->expects($this->never())->method('install');
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Refused a bundle install'),
			['actor' => 'someone', 'type' => 'demo.type']
		);

		$this->assertSame(403, $this->controllerFor(isAdmin: false)->install()->getStatus());

	}//end testARefusedInstallIsLogged()

	/**
	 * The documented upgrade action sends a JSON `true`; the controller casts it
	 * to "1", and the allowance must still be stored as on, so installs work.
	 *
	 * @return void
	 */
	public function testAJsonTrueTurnsTheAllowanceOn(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())
			->method('setValueString')
			->with('openregister', 'federated_config_allow_unverified_bundles', 'true');
		$service = new FederatedConfigService(
			new FederatedConfigTransport(
				$this->createMock(\OCA\OpenRegister\Service\Credential\CredentialBrokerService::class),
				$this->createMock(\OCA\OpenRegister\Service\Config\BundleSigner::class),
				$this->createMock(\OCP\Http\Client\IClientService::class)
			),
			$this->createMock(\OCA\OpenRegister\Service\Config\ShareableConfigTypeRegistry::class),
			new \OCA\OpenRegister\Service\Config\FederatedConfigRuntime($appConfig, $this->createMock(\Psr\Log\LoggerInterface::class))
		);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $name, mixed $default = null): mixed => match ($name) {
				'field' => 'allowUnverifiedBundles',
				'value' => true,
				default => $default,
			}
		);
		$this->userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->groupManager->method('isAdmin')->willReturn(true);
		$controller = FederatedConfigControllerFactory::create(
			'openregister',
			$this->request,
			$service,
			$this->createMock(FederatedConfigAccess::class),
			new \OCA\OpenRegister\Controller\Support\ControllerSession($this->userSession, $this->groupManager, $this->createMock(\Psr\Log\LoggerInterface::class)),
			$this->createMock(IConfig::class));

		$this->assertSame(200, $controller->setTrust()->getStatus());

	}//end testAJsonTrueTurnsTheAllowanceOn()
}//end class

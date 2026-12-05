<?php

/**
 * An instance that declares none of the hardening controls behaves as before.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Hardening
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hardening;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Middleware\InboundCall;
use OCA\OpenRegister\Middleware\PrincipalBarMiddleware;
use OCA\OpenRegister\Service\Hardening\HardeningAuditWriter;
use OCA\OpenRegister\Service\Hardening\HardeningPolicy;
use OCA\OpenRegister\Service\Hardening\LastAdministratorGuard;
use OCA\OpenRegister\Service\Hardening\PrincipalBars;
use OCA\OpenRegister\Service\Rbac\SecondFactorReadGate;
use OCP\AppFramework\Utility\IControllerMethodReflector;
use OCP\Authentication\TwoFactorAuth\IRegistry;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every control of the change, on an app configuration and definitions that declare nothing.
 */
class InstanceDeclaringNothingTest extends TestCase {

	/**
	 * An app configuration that holds no value at all: every read answers its default.
	 *
	 * @return IAppConfig The configuration.
	 */
	private function emptyConfig(): IAppConfig {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);
		$config->expects($this->never())->method('setValueString');

		return $config;
	}//end emptyConfig()

	/**
	 * No address list binds a surface; any address comes in.
	 *
	 * @return void
	 */
	public function testNoSurfaceIsBoundToAddresses(): void {
		$policy = new HardeningPolicy(appConfig: $this->emptyConfig());
		foreach (['admin', 'api'] as $surface) {
			$this->assertSame(expected: [], actual: $policy->addressAllowlist(surface: $surface));
			$this->assertTrue(condition: $policy->allowsAddress(surface: $surface, address: '203.0.113.7'));
		}
	}//end testNoSurfaceIsBoundToAddresses()

	/**
	 * Nobody is barred, so every write goes on.
	 *
	 * @return void
	 */
	public function testNobodyIsBarred(): void {
		$bars = new PrincipalBars(appConfig: $this->emptyConfig(), audit: $this->createMock(originalClassName: HardeningAuditWriter::class));
		$this->assertSame(expected: [], actual: $bars->all());

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getMethod')->willReturn('POST');
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('jan');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$middleware = new PrincipalBarMiddleware(
			call: new InboundCall(
				request: $request,
				userSession: $session,
				reflector: $this->createMock(originalClassName: IControllerMethodReflector::class),
				logger: $this->createMock(originalClassName: LoggerInterface::class)
			),
			bars: $bars
		);
		$middleware->beforeController(controller: 'C', methodName: 'create');
		$this->addToAssertionCount(count: 1);
	}//end testNobodyIsBarred()

	/**
	 * A schema and register declaring no second factor are read without one.
	 *
	 * @return void
	 */
	public function testNoSecondFactorIsRequired(): void {
		$registry = $this->createMock(originalClassName: IRegistry::class);
		$registry->method('getProviderStates')->willReturn([]);
		$register = new Register();
		$register->setTitle('Zaken');
		$registers = $this->createMock(originalClassName: RegisterMapperInterface::class);
		$registers->method('getAllRegisterIdsWithSchema')->willReturn([1]);
		$registers->method('find')->willReturn($register);

		$gate = new SecondFactorReadGate(
			registry: $registry,
			users: $this->createMock(originalClassName: IUserManager::class),
			session: $this->createMock(originalClassName: ISession::class),
			registers: $registers,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$schema = new Schema();
		$schema->setId(7);
		$schema->setTitle('Zaak');

		$this->assertNull(actual: $gate->readRefusal(schema: $schema, userId: 'jan'));
		$this->assertNull(actual: $gate->readRefusal(schema: $schema, userId: null));
	}//end testNoSecondFactorIsRequired()

	/**
	 * A definition without a manage rule may have its authorization emptied, as before.
	 *
	 * @return void
	 */
	public function testNoManageRuleGuardsNothing(): void {
		$this->assertNull(actual: LastAdministratorGuard::refusal(kind: 'schema', name: 'Zaak', stored: null, document: ['authorization' => []]));
		$this->assertNull(actual: LastAdministratorGuard::refusal(kind: 'register', name: 'Zaken', stored: [], document: ['authorization' => null]));
	}//end testNoManageRuleGuardsNothing()
}//end class

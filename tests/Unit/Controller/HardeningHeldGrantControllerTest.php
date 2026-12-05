<?php

/**
 * A held grant is applied only on a second administrator's fresh confirmation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\HardeningHeldGrantController;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterAccessChangeLogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaAccessChangeLogInterface;
use OCA\OpenRegister\Service\Hardening\ElevationRequiredException;
use OCA\OpenRegister\Service\Hardening\ElevationServiceInterface;
use OCA\OpenRegister\Service\Hardening\GrantHold;
use OCA\OpenRegister\Service\Hardening\GrantShare;
use OCA\OpenRegister\Service\Hardening\HardeningAuditWriter;
use OCA\OpenRegister\Service\RegisterServiceInterface;
use OCA\OpenRegister\Service\Registers\RegisterCacheHandlerInterface;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Confirm, reject, and the refusals around them.
 */
class HardeningHeldGrantControllerTest extends TestCase {

	/**
	 * The stored app configuration.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The register writes made.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $writes = [];

	/**
	 * The access change log rows written.
	 *
	 * @var int
	 */
	private int $logged = 0;

	/**
	 * A real hold over in-memory configuration, with one register grant held by anna.
	 *
	 * @return array{0: GrantHold, 1: string} The hold and the held grant's id.
	 */
	private function heldByAnna(): array {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$share = $this->createMock(originalClassName: GrantShare::class);
		$share->method('ofRegister')->willReturn(100.0);

		$hold = new GrantHold(appConfig: $appConfig, share: $share, audit: $this->createMock(originalClassName: HardeningAuditWriter::class));
		$this->config[GrantHold::THRESHOLD_KEY] = '10';
		$held = $hold->hold(target: $this->register(), document: ['authorization' => ['read' => ['iedereen'], 'manage' => ['beheer']]], requestedBy: 'anna');

		return [$hold, $held['id']];
	}//end heldByAnna()

	/**
	 * The register the grant is on.
	 *
	 * @return Register The register.
	 */
	private function register(): Register {
		$register = new Register();
		$register->setId(3);
		$register->setTitle('Personeel');
		$register->setAuthorization(['manage' => ['beheer']]);

		return $register;
	}//end register()

	/**
	 * The controller, signed in as an administrator.
	 *
	 * @param GrantHold $hold     The hold.
	 * @param string    $userId   The signed-in administrator.
	 * @param bool      $elevated Whether the session is freshly signed in.
	 *
	 * @return HardeningHeldGrantController The controller.
	 */
	private function controller(GrantHold $hold, string $userId, bool $elevated=true): HardeningHeldGrantController {
		$elevation = $this->createMock(originalClassName: ElevationServiceInterface::class);
		if ($elevated === false) {
			$elevation->method('requireElevated')->willThrowException(new ElevationRequiredException(periodSeconds: 900));
		}

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($userId);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$registers = $this->createMock(originalClassName: RegisterServiceInterface::class);
		$registers->method('find')->willReturnCallback(fn (): Register => $this->register());
		$registers->method('updateFromArray')->willReturnCallback(
			function (int $id, array $data): Register {
				$this->writes[] = ['id' => $id] + $data;
				$register = $this->register();
				$register->setAuthorization($data['authorization']);
				return $register;
			}
		);

		$registerLog = $this->createMock(originalClassName: RegisterAccessChangeLogInterface::class);
		$registerLog->method('recordRegisterChange')->willReturnCallback(
			function (): void {
				$this->logged++;
			}
		);

		return new HardeningHeldGrantController(
			request: $this->createMock(originalClassName: IRequest::class),
			holds: $hold,
			elevation: $elevation,
			userSession: $session,
			registers: $registers,
			schemas: $this->createMock(originalClassName: SchemaMapperInterface::class),
			registerCache: $this->createMock(originalClassName: RegisterCacheHandlerInterface::class),
			registerLog: $registerLog,
			schemaLog: $this->createMock(originalClassName: SchemaAccessChangeLogInterface::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end controller()

	/**
	 * A second administrator's confirmation applies the grant as asked and logs it.
	 *
	 * @return void
	 */
	public function testASecondAdministratorConfirmsAndTheGrantIsApplied(): void {
		[$hold, $id] = $this->heldByAnna();

		$this->assertArrayHasKey($id, (array) $this->controller(hold: $hold, userId: 'bert')->index()->getData()['heldGrants']);
		$response = $this->controller(hold: $hold, userId: 'bert')->confirm(id: $id);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([['id' => 3, 'authorization' => ['read' => ['iedereen'], 'manage' => ['beheer']]]], $this->writes);
		$this->assertSame(1, $this->logged);
		$this->assertSame([], $hold->all());
	}//end testASecondAdministratorConfirmsAndTheGrantIsApplied()

	/**
	 * The author cannot confirm their own grant; nothing is applied and it stays held.
	 *
	 * @return void
	 */
	public function testTheAuthorCannotConfirm(): void {
		[$hold, $id] = $this->heldByAnna();

		$response = $this->controller(hold: $hold, userId: 'anna')->confirm(id: $id);

		$this->assertSame(403, $response->getStatus());
		$this->assertSame([], $this->writes);
		$this->assertArrayHasKey($id, $hold->all());
	}//end testTheAuthorCannotConfirm()

	/**
	 * A rejection applies nothing; a stale session and an unknown id are refused.
	 *
	 * @return void
	 */
	public function testRejectAndRefusals(): void {
		[$hold, $id] = $this->heldByAnna();

		$this->assertSame(403, $this->controller(hold: $hold, userId: 'bert', elevated: false)->confirm(id: $id)->getStatus());
		$this->assertSame(404, $this->controller(hold: $hold, userId: 'bert')->confirm(id: 'nope')->getStatus());
		$this->assertSame(200, $this->controller(hold: $hold, userId: 'bert')->reject(id: $id)->getStatus());
		$this->assertSame([], $this->writes);
		$this->assertSame([], $hold->all());
	}//end testRejectAndRefusals()
}//end class

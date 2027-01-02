<?php

/**
 * A held grant is applied only on a second administrator's fresh confirmation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\HardeningHeldGrantController;
use OCA\OpenRegister\Controller\Support\HardeningAdministrator;
use OCA\OpenRegister\Controller\Support\HardeningHeldGrantServices;
use OCA\OpenRegister\Controller\Support\HardeningHeldGrants;
use OCA\OpenRegister\Controller\Support\HeldGrantApplier;
use OCA\OpenRegister\Controller\Support\HeldGrantChangeLog;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\AuthorizationAuditService;
use OCA\OpenRegister\Service\Hardening\ElevationRequiredException;
use OCA\OpenRegister\Service\Hardening\ElevationServiceInterface;
use OCA\OpenRegister\Service\Hardening\GrantHold;
use OCA\OpenRegister\Service\Hardening\GrantShare;
use OCA\OpenRegister\Service\Hardening\HardeningAuditWriter;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterCacheHandlerInterface;
use OCP\AppFramework\Db\DoesNotExistException;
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
	 * Whether writing the access change log row fails.
	 *
	 * @var bool
	 */
	private bool $logFails = false;

	/**
	 * A real hold over in-memory configuration, with one register grant held by anna.
	 *
	 * @return array{0: GrantHold, 1: string} The hold and the held grant's id.
	 */
	private function heldByAnna(): array {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$share = $this->createMock(GrantShare::class);
		$share->method('ofRegister')->willReturn(100.0);

		$hold = new GrantHold(appConfig: $appConfig, share: $share, audit: $this->createMock(HardeningAuditWriter::class));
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
	private function controller(GrantHold $hold, string $userId, bool $elevated=true, ?SchemaMapperInterface $schemas=null, ?AuthorizationAuditService $schemaLog=null, ?LoggerInterface $logger=null, bool $targetGone=false): HardeningHeldGrantController {
		$elevation = $this->createMock(ElevationServiceInterface::class);
		if ($elevated === false) {
			$elevation->method('requireElevated')->willThrowException(new ElevationRequiredException(periodSeconds: 900));
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($userId);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$registers = $this->createMock(RegisterServiceInterface::class);
		if ($targetGone === true) {
			$registers->method('find')->willThrowException(new DoesNotExistException('gone'));
		}

		if ($targetGone === false) {
			$registers->method('find')->willReturnCallback(fn (): Register => $this->register());
		}

		$registers->method('updateFromArray')->willReturnCallback(
			function (int $id, array $data): Register {
				$this->writes[] = ['id' => $id] + $data;
				$register = $this->register();
				$register->setAuthorization($data['authorization']);
				return $register;
			}
		);

		$registerLog = $this->createMock(AuthorizationAuditService::class);
		$registerLog->method('recordRegisterChange')->willReturnCallback(
			function (): void {
				$this->logged++;
				if ($this->logFails === true) {
					throw new \RuntimeException('audit table gone');
				}
			}
		);

		return new HardeningHeldGrantController(
			request: $this->createMock(IRequest::class),
			services: new HardeningHeldGrantServices(
				grants: new HardeningHeldGrants(
					holds: $hold,
					applier: new HeldGrantApplier(
				registers: $registers,
				schemas: ($schemas ?? $this->createMock(SchemaMapperInterface::class)),
				registerCache: $this->createMock(RegisterCacheHandlerInterface::class),
				changeLog: new HeldGrantChangeLog(
					registerLog: ($schemaLog ?? $registerLog),
					schemaLog: ($schemaLog ?? $registerLog),
					logger: ($logger ?? $this->createMock(LoggerInterface::class))
				)
			)
				),
				admin: new HardeningAdministrator(
					userSession: $session,
					elevation: $elevation
				)
			)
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

	/**
	 * A held grant that would leave its register without an administrator is refused at confirm time, and stays held.
	 *
	 * @return void
	 */
	public function testConfirmingAGrantThatRemovesTheLastAdministratorIsAConflict(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$share = $this->createMock(GrantShare::class);
		$share->method('ofRegister')->willReturn(100.0);
		$hold = new GrantHold(appConfig: $appConfig, share: $share, audit: $this->createMock(HardeningAuditWriter::class));
		$this->config[GrantHold::THRESHOLD_KEY] = '10';
		$held = $hold->hold(target: $this->register(), document: ['authorization' => ['read' => ['iedereen']]], requestedBy: 'anna');

		$response = $this->controller(hold: $hold, userId: 'bert')->confirm(id: $held['id']);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('last_administrator', $response->getData()['reason']);
		$this->assertSame([], $this->writes);
		$this->assertArrayHasKey($held['id'], $hold->all());
	}//end testConfirmingAGrantThatRemovesTheLastAdministratorIsAConflict()

	/**
	 * A held grant whose register was deleted meanwhile is answered 404, not a server error, and stays held.
	 *
	 * @return void
	 */
	public function testAGrantWhoseTargetIsGoneIsNotFound(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$share = $this->createMock(GrantShare::class);
		$share->method('ofRegister')->willReturn(100.0);
		$hold = new GrantHold(appConfig: $appConfig, share: $share, audit: $this->createMock(HardeningAuditWriter::class));
		$this->config[GrantHold::THRESHOLD_KEY] = '10';
		$held = $hold->hold(target: $this->register(), document: ['authorization' => ['read' => ['iedereen']]], requestedBy: 'anna');

		$response = $this->controller(hold: $hold, userId: 'bert', targetGone: true)->confirm(id: $held['id']);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame([], $this->writes);
		$this->assertArrayHasKey($held['id'], $hold->all());
	}//end testAGrantWhoseTargetIsGoneIsNotFound()

	/**
	 * Reject has the same refusals as confirm: a stale session, an unknown id, the author's own grant.
	 *
	 * @return void
	 */
	public function testRejectRefusesAStaleSessionAnUnknownIdAndTheAuthor(): void {
		[$hold, $id] = $this->heldByAnna();

		$stale = $this->controller(hold: $hold, userId: 'bert', elevated: false)->reject(id: $id);
		$this->assertSame(403, $stale->getStatus());
		$this->assertSame(404, $this->controller(hold: $hold, userId: 'bert')->reject(id: 'nope')->getStatus());
		$own = $this->controller(hold: $hold, userId: 'anna')->reject(id: $id);
		$this->assertSame(403, $own->getStatus());
		$this->assertStringContainsString('different administrator', $own->getData()['error']);
		$this->assertArrayHasKey($id, $hold->all());
	}//end testRejectRefusesAStaleSessionAnUnknownIdAndTheAuthor()

	/**
	 * A grant gone between the check and the settle (another administrator was first) answers 404 and applies nothing.
	 *
	 * @return void
	 */
	public function testAGrantSettledMeanwhileIsNotFound(): void {
		$held = ['id' => 'h1', 'kind' => 'register', 'targetId' => 3, 'name' => 'Personeel', 'authorization' => ['manage' => ['beheer'], 'read' => ['iedereen']], 'requestedBy' => 'anna'];
		$hold = $this->createMock(GrantHold::class);
		$hold->method('all')->willReturn(['h1' => $held]);
		$hold->method('confirm')->willReturn(null);
		$hold->method('reject')->willReturn(null);

		$confirmed = $this->controller(hold: $hold, userId: 'bert')->confirm(id: 'h1');
		$rejected  = $this->controller(hold: $hold, userId: 'bert')->reject(id: 'h1');

		$this->assertSame(404, $confirmed->getStatus());
		$this->assertSame(404, $rejected->getStatus());
		$this->assertSame([], $this->writes);
	}//end testAGrantSettledMeanwhileIsNotFound()

	/**
	 * A confirmed schema grant is written to the schema and logged in the schema access log.
	 *
	 * @return void
	 */
	public function testAConfirmedSchemaGrantIsWrittenToTheSchema(): void {
		$schema = new Schema();
		$schema->setId(8);
		$schema->setTitle('Dossier');
		$schema->setAuthorization(['manage' => ['beheer']]);
		$held = ['id' => 'h2', 'kind' => 'schema', 'targetId' => 8, 'name' => 'Dossier', 'authorization' => ['manage' => ['beheer'], 'read' => ['iedereen']], 'requestedBy' => 'anna'];
		$hold = $this->createMock(GrantHold::class);
		$hold->method('all')->willReturn(['h2' => $held]);
		$hold->expects($this->once())->method('confirm')->with('h2', 'bert')->willReturn($held);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->with(8)->willReturn($schema);
		$schemas->expects($this->once())->method('updateFromArray')
			->with(8, ['authorization' => $held['authorization']])
			->willReturnCallback(
				function (int $id, array $object) use ($schema): Schema {
					$updated = clone $schema;
					$updated->setAuthorization($object['authorization']);
					return $updated;
				}
			);
		$schemaLog = $this->createMock(AuthorizationAuditService::class);
		$schemaLog->expects($this->once())->method('recordSchemaChange');

		$response = $this->controller(hold: $hold, userId: 'bert', schemas: $schemas, schemaLog: $schemaLog)->confirm(id: 'h2');

		$this->assertSame(['id' => 'h2', 'confirmed' => true, 'kind' => 'schema', 'targetId' => 8], $response->getData());
		$this->assertSame([], $this->writes);
	}//end testAConfirmedSchemaGrantIsWrittenToTheSchema()

	/**
	 * A held grant whose schema was deleted meanwhile is answered 404, not a server error, and is neither applied nor settled.
	 *
	 * @return void
	 */
	public function testASchemaGrantWhoseSchemaIsGoneIsNotFound(): void {
		$held = ['id' => 'h3', 'kind' => 'schema', 'targetId' => 9, 'name' => 'Verwijderd', 'authorization' => ['read' => ['iedereen']], 'requestedBy' => 'anna'];
		$hold = $this->createMock(GrantHold::class);
		$hold->method('all')->willReturn(['h3' => $held]);
		$hold->expects($this->never())->method('confirm');

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->with(9)->willThrowException(new DoesNotExistException('gone'));
		$schemas->expects($this->never())->method('updateFromArray');

		$response = $this->controller(hold: $hold, userId: 'bert', schemas: $schemas)->confirm(id: 'h3');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'The register or schema this grant targets no longer exists.'], $response->getData());
	}//end testASchemaGrantWhoseSchemaIsGoneIsNotFound()

	/**
	 * A failing access change log never undoes the applied grant; it is logged as a warning.
	 *
	 * @return void
	 */
	public function testAFailingAccessLogKeepsTheAppliedGrant(): void {
		[$hold, $id] = $this->heldByAnna();
		$this->logFails = true;
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('not written to the access change log'));

		$response = $this->controller(hold: $hold, userId: 'bert', logger: $logger)->confirm(id: $id);

		$this->assertSame(200, $response->getStatus());
		$this->assertCount(1, $this->writes);
	}//end testAFailingAccessLogKeepsTheAppliedGrant()
}//end class

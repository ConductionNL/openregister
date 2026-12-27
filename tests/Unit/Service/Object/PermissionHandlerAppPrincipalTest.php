<?php

/**
 * Unit tests for the app principal on the object plane.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Object
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\AppPrincipalContext;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Rbac\AuthorizationRuleEvaluator;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A create by a caller without a session is admitted for `app:<id>` only while that app acts.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class PermissionHandlerAppPrincipalTest extends TestCase {
	private PermissionHandler $handler;

	/** @var array<int, array{message: string, context: array}> Info lines the handler logged. */
	private array $infoLines = [];

	protected function setUp(): void {
		(new AuthorizationRuleEvaluator())->forgetRecordedRefusals();

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturnCallback(
			static fn (string $app, string $key, bool $default = false): bool => $default
		);

		$register = new Register();
		$register->setId(10);
		$register->setAuthorization(null);
		$register->setConfiguration([]);
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('getFirstRegisterWithSchema')->willReturn(10);
		$registerMapper->method('find')->willReturn($register);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $class) use ($registerMapper) {
				if ($class === RegisterMapperInterface::class) {
					return $registerMapper;
				}

				throw new \RuntimeException('Not available: ' . $class);
			}
		);

		$this->infoLines = [];
		$logger          = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(
			function (string|\Stringable $message, array $context = []): void {
				$this->infoLines[] = ['message' => (string) $message, 'context' => $context];
			}
		);

		$this->handler = PermissionHandlerFactory::create(
			$userSession,
			$this->createMock(IUserManager::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(MagicMapper::class),
			$this->createMock(ConditionMatcher::class),
			$appConfig,
			$logger,
			$container
		);
	}

	protected function tearDown(): void {
		(new AuthorizationRuleEvaluator())->forgetRecordedRefusals();
	}

	private function schema(int $id, ?array $authorization): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setAuthorization($authorization);
		$schema->setTitle('Schema ' . $id);
		return $schema;
	}

	private function may(Schema $schema, string $action): bool {
		return $this->handler->hasPermission(ask: new PermissionAsk(schema: $schema, action: $action));
	}

	public function testTheGrantedAppMayCreateWhileItActs(): void {
		$schema = $this->schema(1, ['create' => ['app:portaliq'], 'read' => ['behandelaars']]);

		$this->assertTrue(AppPrincipalContext::run('portaliq', fn (): bool => $this->may($schema, 'create')));
	}

	public function testOutsideTheContextTheGrantAdmitsNobody(): void {
		$schema = $this->schema(2, ['create' => ['app:portaliq']]);

		$this->assertFalse($this->may($schema, 'create'));
	}

	public function testAnotherAppIsNotAdmitted(): void {
		$schema = $this->schema(3, ['create' => ['app:portaliq']]);

		$this->assertFalse(AppPrincipalContext::run('learniq', fn (): bool => $this->may($schema, 'create')));
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function otherVerbs(): array {
		return ['read' => ['read'], 'update' => ['update'], 'delete' => ['delete']];
	}

	#[DataProvider('otherVerbs')]
	public function testOnlyCreateIsAdmittedForTheApp(string $action): void {
		$schema = $this->schema(4, [$action => ['app:portaliq'], 'create' => ['app:portaliq']]);

		$this->assertFalse(AppPrincipalContext::run('portaliq', fn (): bool => $this->may($schema, $action)));
	}

	public function testAScopeThatAdmitsReadAndUpdateAsksTheRulesForThoseVerbs(): void {
		$schema = $this->schema(40, ['read' => ['app:openconnector'], 'update' => ['app:openconnector'], 'create' => ['app:openconnector'], 'delete' => ['app:openconnector']]);

		$verdicts = AppPrincipalContext::run(
			'openconnector',
			fn (): array => array_map(fn (string $verb): bool => $this->may($schema, $verb), ['read' => 'read', 'update' => 'update', 'delete' => 'delete']),
			['read', 'create', 'update']
		);

		$this->assertSame(['read' => true, 'update' => true, 'delete' => false], $verdicts);
	}

	public function testAWidenedScopeStillNeedsARuleNamingTheApp(): void {
		$schema = $this->schema(41, ['update' => ['behandelaars'], 'create' => ['app:openconnector']]);

		$this->assertFalse(AppPrincipalContext::run('openconnector', fn (): bool => $this->may($schema, 'update'), ['read', 'create', 'update']));
	}

	/**
	 * @return array<string, array{0: array<string, mixed>|null}>
	 */
	public static function blocksWithoutACreateRule(): array {
		return [
			'no block'         => [null],
			'no create rule'   => [['read' => ['public']]],
			'empty create'     => [['create' => []]],
		];
	}

	#[DataProvider('blocksWithoutACreateRule')]
	public function testASchemaThatNamesNoCreateRuleGrantsTheAppNothing(?array $authorization): void {
		$schema = $this->schema(5, $authorization);

		$this->assertFalse(AppPrincipalContext::run('portaliq', fn (): bool => $this->may($schema, 'create')));
	}

	public function testTheVerdictOutsideIsNotRememberedInsideOrTheOtherWayRound(): void {
		$schema = $this->schema(6, ['create' => ['app:portaliq']]);

		$this->assertFalse($this->may($schema, 'create'));
		$this->assertTrue(AppPrincipalContext::run('portaliq', fn (): bool => $this->may($schema, 'create')));
		$this->assertFalse(AppPrincipalContext::run('learniq', fn (): bool => $this->may($schema, 'create')));
		$this->assertFalse($this->may($schema, 'create'));
	}

	public function testAPublicCreateStaysOpenInsideTheContext(): void {
		$schema = $this->schema(7, ['create' => ['public']]);

		$this->assertTrue(AppPrincipalContext::run('portaliq', fn (): bool => $this->may($schema, 'create')));
	}

	/**
	 * The admitted app is logged with its principal and the schema; nothing is logged for an app that is refused.
	 *
	 * @return void
	 */
	public function testAnAdmissionIsLoggedWithThePrincipalAndTheSchema(): void {
		$schema = $this->schema(7, ['create' => ['app:portaliq']]);

		$this->assertFalse(AppPrincipalContext::run('learniq', fn (): bool => $this->may($schema, 'create')));
		$this->assertSame([], $this->admissions());

		$this->assertTrue(AppPrincipalContext::run('portaliq', fn (): bool => $this->may($schema, 'create')));
		$admissions = $this->admissions();
		$this->assertCount(1, $admissions);
		$this->assertSame('app:portaliq', $admissions[0]['principal']);
		$this->assertSame(7, $admissions[0]['schemaId']);
		$this->assertArrayHasKey('organisation', $admissions[0]);
	}

	/**
	 * The contexts of the admission lines logged so far.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function admissions(): array {
		$lines = array_filter(
			$this->infoLines,
			static fn (array $line): bool => str_contains($line['message'], 'An app principal acting for an organisation was admitted')
		);
		return array_values(array_map(static fn (array $line): array => $line['context'], $lines));
	}
}

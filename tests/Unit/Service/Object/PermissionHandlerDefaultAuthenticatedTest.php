<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Rbac\AuthorizationRuleEvaluator;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * An unmarked schema requires an authenticated caller, and a refusal by that default is logged once per schema.
 *
 * @spec openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-an-unmarked-schema-must-require-an-authenticated-caller
 * @spec openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-a-refusal-on-the-default-must-be-observable
 */
class PermissionHandlerDefaultAuthenticatedTest extends TestCase {

	/** @var list<array{message: string, context: array<string, mixed>}> Every info line logged. */
	private array $logged = [];

	protected function setUp(): void {
		(new AuthorizationRuleEvaluator())->forgetRecordedRefusals();
		$this->logged = [];
	}

	protected function tearDown(): void {
		(new AuthorizationRuleEvaluator())->forgetRecordedRefusals();
	}

	/**
	 * A handler for one caller, over one register.
	 *
	 * @param string|null $uid                   The signed-in user, null for an anonymous caller.
	 * @param array|null  $registerAuthorization The register's authorization block.
	 *
	 * @return PermissionHandler
	 */
	private function handler(?string $uid, ?array $registerAuthorization = null): PermissionHandler {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturn($user);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn([]);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(
			function (string|\Stringable $message, array $context = []): void {
				$this->logged[] = ['message' => (string) $message, 'context' => $context];
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturnCallback(
			static fn (string $app, string $key, bool $default = false): bool => $default
		);

		$register = new Register();
		$register->setId(10);
		$register->setAuthorization($registerAuthorization);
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

		return PermissionHandlerFactory::create(
			$userSession,
			$userManager,
			$groupManager,
			$this->createMock(SchemaMapper::class),
			$this->createMock(MagicMapper::class),
			$this->createMock(ConditionMatcher::class),
			$appConfig,
			$logger,
			$container
		);
	}

	/**
	 * A schema with the given block.
	 *
	 * @param int        $id            The schema id.
	 * @param array|null $authorization The block.
	 *
	 * @return Schema
	 */
	private function schema(int $id, ?array $authorization): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug('schema-' . $id);
		$schema->setTitle('Schema ' . $id);
		$schema->setAuthorization($authorization);
		return $schema;
	}

	/**
	 * Whether the caller may read the schema.
	 *
	 * @param PermissionHandler $handler The handler.
	 * @param Schema            $schema  The schema.
	 *
	 * @return bool
	 */
	private static function reads(PermissionHandler $handler, Schema $schema): bool {
		return $handler->hasPermission(ask: new PermissionAsk(schema: $schema, action: 'read'));
	}

	/**
	 * The pair on one unmarked schema: anonymous gets nothing, a signed-in caller without groups gets in.
	 *
	 * @return void
	 */
	public function testAnUnmarkedSchemaAdmitsTheSignedInCallerAndRefusesTheAnonymousOne(): void {
		$schema = $this->schema(1, null);

		$this->assertFalse(self::reads($this->handler(null), $schema), 'anonymous');
		$this->assertTrue(self::reads($this->handler('alice'), $schema), 'signed in, no groups');
	}

	/**
	 * An empty block is unmarked too.
	 *
	 * @return void
	 */
	public function testAnEmptyBlockIsUnmarked(): void {
		$this->assertFalse(self::reads($this->handler(null), $this->schema(2, [])));
	}

	/**
	 * The register cascade is unchanged: a register rule for `public` still opens an unmarked schema.
	 *
	 * @return void
	 */
	public function testARegisterRuleStillWinsOverTheDefault(): void {
		$this->assertTrue(self::reads($this->handler(null, ['read' => ['public']]), $this->schema(3, null)));
	}

	/**
	 * The explicit shapes answer as before: `public` admits anonymous, `authenticated` and a named group do not.
	 *
	 * @return void
	 */
	public function testTheExplicitShapesAreUnchanged(): void {
		$anonymous = $this->handler(null);
		$this->assertTrue(self::reads($anonymous, $this->schema(4, ['read' => ['public']])));
		$this->assertTrue(self::reads($anonymous, $this->schema(5, ['public' => true])));
		$this->assertFalse(self::reads($anonymous, $this->schema(6, ['read' => ['authenticated']])));
		$this->assertFalse(self::reads($anonymous, $this->schema(7, ['read' => ['editors']])));
	}

	/**
	 * A default refusal is logged once per schema, names the schema and the remedy, and says the default decided.
	 *
	 * @return void
	 */
	public function testADefaultRefusalIsLoggedOncePerSchemaWithTheRemedy(): void {
		$handler = $this->handler(null);
		$schema  = $this->schema(8, null);
		foreach (['read', 'read', 'update', 'read'] as $action) {
			$this->assertFalse($handler->hasPermission(ask: new PermissionAsk(schema: $schema, action: $action)));
		}

		$lines = array_values(array_filter($this->logged, static fn (array $line): bool => ($line['context']['cause'] ?? null) === 'absent-default'));
		$this->assertCount(1, $lines);
		$this->assertSame('schema-8', $lines[0]['context']['schema']);
		$this->assertStringContainsString('by the default', $lines[0]['message']);
		$this->assertStringContainsString('`public` group', $lines[0]['message']);
	}

	/**
	 * A refusal by a declared rule is not marked as the default's.
	 *
	 * @return void
	 */
	public function testARuleRefusalIsNotMarkedAsTheDefault(): void {
		$this->assertFalse(self::reads($this->handler(null), $this->schema(9, ['read' => ['editors']])));

		$causes = array_map(static fn (array $line): mixed => ($line['context']['cause'] ?? null), $this->logged);
		$this->assertNotContains('absent-default', $causes);
		$this->assertContains('rule-refused', $causes);
	}
}//end class

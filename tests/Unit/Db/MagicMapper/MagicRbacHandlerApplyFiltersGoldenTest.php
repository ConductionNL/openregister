<?php

/**
 * Golden test for MagicRbacHandler::applyRbacFilters().
 *
 * Records every query-builder call the RBAC filter makes, and its log lines,
 * per caller (anonymous, member, admin), authorization block, action and
 * table, so a decomposition keeps the exact predicate. Re-record with
 * UPDATE_GOLDEN=1.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\RbacFilterCall;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\AuthorizationUnresolvableException;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacFilterCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacQueryMatch::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationColumn::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyQuestion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyRowTest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantedRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacFallbacks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\AuthorizationBlock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationListTerm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearances::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClearanceResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UndecidablePosture::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationRuleEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NestedMatchPath::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Exception\AuthorizationUnresolvableException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\DenyRowSql::class)]
class MagicRbacHandlerApplyFiltersGoldenTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private const FIXTURE = __DIR__ . '/fixtures/rbac-apply-filters-golden.json';

	private const EDGE_FIXTURE = __DIR__ . '/fixtures/rbac-apply-filters-edge-golden.json';

	private array $logs = [];

	private bool $webRequest = false;

	private bool $unresolvable = false;

	private bool $statusMissing = false;

	private static function authorizations(): array {
		return [
			'none' => null,
			'empty' => [],
			'public read' => ['read' => ['public']],
			'group read' => ['read' => ['team-a']],
			'other group read' => ['read' => ['team-z']],
			'authenticated read' => ['read' => ['authenticated']],
			'conditional read' => ['read' => [['group' => 'team-a', 'match' => ['status' => 'open']]]],
			'conditional other group' => ['read' => [['group' => 'team-z', 'match' => ['status' => 'open']]]],
			'two rules' => ['read' => ['team-z', ['group' => 'team-a', 'match' => ['_owner' => '$userId']]]],
			'update only' => ['update' => ['team-a']],
			'read and update' => ['read' => ['team-a'], 'update' => ['public']],
			'unknown rule shape' => ['read' => [42]],
			'deny my group' => ['read' => ['team-a'], 'deny' => ['read' => ['team-a']]],
			'deny conditional' => ['read' => ['public'], 'deny' => ['read' => [['group' => 'team-a', 'match' => ['status' => 'closed']]]]],
			'deny other group' => ['read' => ['authenticated'], 'deny' => ['read' => ['team-q']]],
		];
	}//end authorizations()

	private static function callers(): array {
		return [
			'anonymous' => [null, []],
			'anonymous evaluation' => ['@anonymous', []],
			'member' => ['jan', ['team-a']],
			'outsider' => ['piet', ['team-q']],
			'admin' => ['root', ['admin']],
		];
	}//end callers()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/rbac-default-deny/spec.md#requirement-the-fail-closed-default-shall-be-enforced-consistently-across-all-rbac-paths
	 */
	public function testApplyRbacFiltersMatchesGolden(): void {
		$actual = [];
		foreach (self::callers() as $callerName => [$uid, $groups]) {
			foreach (self::authorizations() as $authName => $authorization) {
				foreach (['read', 'update'] as $action) {
					foreach ([null, 'openregister_table_1_2'] as $table) {
						$name = "{$callerName} / {$authName} / {$action} / " . ($table ?? 'no table');
						$actual[$name] = $this->filter(uid: $uid, groups: $groups, authorization: $authorization, call: [$action, $table]);
					}
				}
			}
		}

		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents(self::FIXTURE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
			$this->addToAssertionCount(1);
			return;
		}

		$expected = json_decode((string) file_get_contents(self::FIXTURE), true);
		foreach ($expected as $name => $outcome) {
			$this->assertSame($outcome, $actual[$name] ?? null, $name);
		}

		$this->assertSame(array_keys($expected), array_keys($actual));
	}//end testApplyRbacFiltersMatchesGolden()

	public function testWebRequestsAndUnresolvableAuthorizationMatchGolden(): void {
		$actual = [];
		$modes = [
			'web request' => [true, false, false],
			'unresolvable' => [false, true, false],
			'web unresolvable' => [true, true, false],
			'web status missing' => [true, false, true],
		];
		foreach ($modes as $modeName => $mode) {
			[$this->webRequest, $this->unresolvable, $this->statusMissing] = $mode;
			foreach (self::callers() as $callerName => [$uid, $groups]) {
				foreach (self::authorizations() as $authName => $authorization) {
					foreach ([null, 'openregister_table_1_2'] as $table) {
						$name = "{$modeName} / {$callerName} / {$authName} / " . ($table ?? 'no table');
						$actual[$name] = $this->filter(uid: $uid, groups: $groups, authorization: $authorization, call: ['read', $table]);
					}
				}
			}
		}

		$this->webRequest = false;
		$this->unresolvable = false;
		$this->statusMissing = false;

		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents(self::EDGE_FIXTURE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
			$this->addToAssertionCount(1);
			return;
		}

		$expected = json_decode((string) file_get_contents(self::EDGE_FIXTURE), true);
		foreach ($expected as $name => $outcome) {
			$this->assertSame($outcome, $actual[$name] ?? null, $name);
		}

		$this->assertSame(array_keys($expected), array_keys($actual));
	}//end testWebRequestsAndUnresolvableAuthorizationMatchGolden()

	private function filter(?string $uid, array $groups, ?array $authorization, array $call): array {
		$this->queryLog = [];
		$this->logs = [];
		$this->builderCount = 0;
		$this->parameterCount = 0;

		$userSession = $this->createMock(IUserSession::class);
		$groupManager = $this->createMock(IGroupManager::class);
		if ($uid !== null && $uid !== '@anonymous') {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$userSession->method('getUser')->willReturn($user);
			$groupManager->method('getUserGroupIds')->willReturn($groups);
			// Nextcloud's own administrator check, as it answers inside allowed_admin_ranges.
			$groupManager->method('isAdmin')->willReturn(in_array('admin', $groups, true));
		}

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'debug', 'info', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					unset($context['file'], $context['line']);
					$this->logs[] = ['log' => $level, 'message' => $message, 'context' => $context];
				}
			);
		}

		$container = $this->createMock(ContainerInterface::class);
		if ($this->unresolvable === true) {
			$permissionHandler = $this->createMock(PermissionHandlerInterface::class);
			$permissionHandler->method('resolveAuthorization')->willThrowException(
				new AuthorizationUnresolvableException('register cascade unreadable')
			);
			$container->method('get')->willReturnCallback(
				static fn (string $id) => ($id === PermissionHandlerInterface::class ? $permissionHandler : throw new \RuntimeException('no ' . $id))
			);
		}

		$healer = null;
		if ($this->statusMissing === true) {
			$healer = $this->createMock(MagicMetadataColumnHealer::class);
			$healer->method('missingFor')->willReturnCallback(
				static fn (string $table): array => ($table === 'openregister_table_1_2' ? ['_status'] : [])
			);
		}

		$args = [
			new MagicMapperIdentity($userSession, $groupManager, $this->createMock(IUserManager::class)),
			new MagicRbacSettings(appConfig: $this->appConfig(), metadataColumns: $healer),
			new MagicRbacSupport($this->createMock(ConditionMatcher::class), $container, $logger),
		];

		$handler = new MagicRbacHandler(...$args);
		if ($this->webRequest === true) {
			$handler = new class(...$args) extends MagicRbacHandler {
				protected function isCommandLine(): bool {
					return false;
				}
			};
		}

		$schema = new Schema();
		$schema->setId(1);
		$schema->setAuthorization($authorization);
		$schema->setTitle('Golden');

		(new \OCA\OpenRegister\Service\Rbac\AuthorizationRuleEvaluator())->forgetRecordedRefusals();
		$outcome = [];
		try {
			$apply = fn () => $handler->applyRbacFilters((new RbacFilterCall(qb: $this->recordingBuilder(), schema: $schema))->forAction($call[0])->onTable($call[1]));
			if ($uid === '@anonymous') {
				(new \OCA\OpenRegister\Service\AnonymousEvaluationContext())->run($apply);
			} else {
				$apply();
			}
		} catch (\Throwable $e) {
			$outcome['thrown'] = get_class($e) . ': ' . $e->getMessage();
		}

		$outcome['queries'] = $this->queryLog;
		$outcome['logs'] = $this->logs;
		return $outcome;
	}//end filter()

	private function appConfig(): IAppConfig {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'deny_enforcement' ? 'enforcing' : $default)
		);
		return $appConfig;
	}//end appConfig()
}//end class

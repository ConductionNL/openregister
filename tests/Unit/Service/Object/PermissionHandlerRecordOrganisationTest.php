<?php

/**
 * The record's own organisation answers a rule on `_organisation`.
 *
 * A record's data can carry an `@self` block and underscore-prefixed keys of
 * its own; neither may answer a rule that matches on the record's metadata.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\ConditionUserResolvers;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\OperatorEvaluator;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementMode;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Tests that a record's data cannot stand in for its organisation.
 *
 * @covers \OCA\OpenRegister\Service\Object\PermissionHandler
 * @uses \OCA\OpenRegister\Service\ConditionUserTokens
 * @uses   \OCA\OpenRegister\Service\Object\DenialQuestion
 * @uses   \OCA\OpenRegister\Service\ConditionMatcher
 * @uses   \OCA\OpenRegister\Service\OperatorEvaluator
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Service\Rbac\DenyEnforcementMode
 * @uses   \OCA\OpenRegister\Service\AnonymousEvaluationContext
 * @uses   \OCA\OpenRegister\Service\Object\PermissionCheck
 * @uses   \OCA\OpenRegister\Service\Rbac\DenyResolver
 * @uses   \OCA\OpenRegister\Service\Rbac\DenyEntryMatcher
 * @uses   \OCA\OpenRegister\Service\Rbac\GrantConstraints
 * @uses   \OCA\OpenRegister\Service\Rbac\ObjectScopeResolver
 * @uses   \OCA\OpenRegister\Service\SystemOperationContext
 * @uses \OCA\OpenRegister\Service\Rbac\RecordMetadataConditions
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope
 * @uses   \OCA\OpenRegister\Service\Object\GroupRuleEntries
 * @uses   \OCA\OpenRegister\Service\Object\GroupRuleRequest
 * @uses   \OCA\OpenRegister\Service\ConditionUserResolvers
 * @uses   \OCA\OpenRegister\Contract\ObjectSelection
 * @uses   \OCA\OpenRegister\Service\Object\PermissionAsk
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionDataServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices
 * @uses   \OCA\OpenRegister\Service\Object\QueryHandlers
 * @uses   \OCA\OpenRegister\Service\Object\QueryPlatform
 * @uses   \OCA\OpenRegister\Service\Object\QueryRefinements
 * @uses   \OCA\OpenRegister\Service\OrganisationContext
 * @uses   \OCA\OpenRegister\Service\Rbac\DenyQuestion
 * @uses   \OCA\OpenRegister\Service\Rbac\McpScope
 * @uses   \OCA\OpenRegister\Service\Rbac\UndeclaredPropertyConditions
 * @uses   \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ListQuery
 * @uses \OCA\OpenRegister\Service\ConditionUserResolvers
 * @uses \OCA\OpenRegister\Service\Object\PermissionAsk
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionDataServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices
 * @uses \OCA\OpenRegister\Service\Rbac\DenyQuestion
 * @uses \OCA\OpenRegister\Service\Rbac\McpScope
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation
 * @uses \OCA\OpenRegister\Service\Rbac\UndecidablePosture
 * @uses \OCA\OpenRegister\Service\Authorization\AuthorizationBlock
 * @uses \OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration
 * @uses \OCA\OpenRegister\Service\Rbac\TokenGrantNarrower
 * @uses   \OCA\OpenRegister\Kernel\Contracts\AdministratorCheck
 * @uses \OCA\OpenRegister\Service\Rbac\NarrowedAuthorization
 * @uses \OCA\OpenRegister\Service\Rbac\NestedMatchPath
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class PermissionHandlerRecordOrganisationTest extends TestCase {

	/**
	 * Subject under test.
	 *
	 * @var PermissionHandler
	 */
	private PermissionHandler $handler;

	/**
	 * Build the handler for `alice`, in group `editors`.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturn($user);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn(['editors']);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException(message: 'not available'));

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturnCallback(
			static fn (string $app, string $key, bool $default = false): bool => $default
		);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = ''): string {
				if ($key === DenyEnforcementMode::CONFIG_KEY) {
					return DenyEnforcementMode::MODE_ENFORCING;
				}

				return $default;
			}
		);

		$logger = new NullLogger();
		$this->handler = \OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory::create(
			userSession: $userSession,
			userManager: $userManager,
			groupManager: $groupManager,
			schemaMapper: $this->createMock(SchemaMapper::class),
			objectEntityMapper: $this->createMock(MagicMapper::class),
			conditionMatcher: new ConditionMatcher(
				users: new ConditionUserResolvers(userSession: $userSession),
				container: $container,
				operatorEvaluator: new OperatorEvaluator(logger: $logger),
				logger: $logger
			),
			appConfig: $appConfig,
			logger: $logger,
			container: $container
		);

	}//end setUp()

	/**
	 * Data that names another organisation, by `@self` or by a body key.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function forgedData(): array {
		return [
			'an @self block'           => [['title' => 'x', '@self' => ['organisation' => 'org-a']]],
			'an _organisation key'     => [['title' => 'x', '_organisation' => 'org-a']],
			'both'                     => [['title' => 'x', '_organisation' => 'org-a', '@self' => ['organisation' => 'org-a']]],
		];

	}//end forgedData()

	/**
	 * An update rule bound to `org-a` does not admit an `org-b` record whose data names `org-a`.
	 *
	 * @param array<string, mixed> $data The record's data.
	 *
	 * @return void
	 */
	#[DataProvider('forgedData')]
	public function testTheRecordsDataDoesNotStandInForItsOrganisation(array $data): void {
		$this->assertFalse(
			$this->handler->hasPermission(
				ask: (new PermissionAsk(schema: $this->schema(), action: 'update'))
					->askedBy(userId: 'alice', objectOwner: 'bob')
					->about(object: $this->record(organisation: 'org-b', data: $data), register: null)
			)
		);

	}//end testTheRecordsDataDoesNotStandInForItsOrganisation()

	/**
	 * The record's own organisation still answers the rule.
	 *
	 * @return void
	 */
	public function testTheRecordsOwnOrganisationAnswers(): void {
		$this->assertTrue(
			$this->handler->hasPermission(
				ask: (new PermissionAsk(schema: $this->schema(), action: 'update'))
					->askedBy(userId: 'alice', objectOwner: 'bob')
					->about(object: $this->record(organisation: 'org-a', data: ['title' => 'x', '@self' => ['organisation' => 'org-b']]), register: null)
			)
		);

	}//end testTheRecordsOwnOrganisationAnswers()

	/**
	 * A user override bound to `org-a` does not admit an `org-b` record whose data names `org-a`.
	 *
	 * @return void
	 */
	public function testAUserOverrideReadsTheRecordsOwnOrganisation(): void {
		$schema = new Schema();
		$schema->setId(93);
		$schema->setTitle('Delegated');
		$schema->setAuthorization(
			[
				'read'   => ['editors'],
				'update' => [['user' => 'alice', 'match' => ['_organisation' => 'org-a']]],
			]
		);

		$this->assertFalse(
			$this->handler->hasPermission(
				ask: (new PermissionAsk(schema: $schema, action: 'update'))
					->askedBy(userId: 'alice', objectOwner: 'bob')
					->about(object: $this->record(organisation: 'org-b', data: ['title' => 'x', '@self' => ['organisation' => 'org-a']]), register: null)
			)
		);

		$own = $this->record(organisation: 'org-a', data: ['title' => 'x']);
		$own->setUuid('rec-3');
		$this->assertTrue(
			$this->handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'update'))->askedBy(userId: 'alice', objectOwner: 'bob')->about(object: $own, register: null))
		);

	}//end testAUserOverrideReadsTheRecordsOwnOrganisation()

	/**
	 * A conditional deny on `org-a` bites an `org-a` record whose data names another organisation.
	 *
	 * @return void
	 */
	public function testAConditionalDenyReadsTheRecordsOwnOrganisation(): void {
		$schema = new Schema();
		$schema->setId(92);
		$schema->setTitle('Frozen');
		$schema->setAuthorization(
			[
				'read'   => ['editors'],
				'update' => ['editors'],
				'deny'   => ['update' => [['group' => 'editors', 'match' => ['_organisation' => 'org-a']]]],
			]
		);

		$this->assertFalse(
			$this->handler->hasPermission(
				ask: (new PermissionAsk(schema: $schema, action: 'update'))
					->askedBy(userId: 'alice', objectOwner: 'bob')
					->about(object: $this->record(organisation: 'org-a', data: ['title' => 'x', '@self' => ['organisation' => 'org-b']]), register: null)
			)
		);
		$other = $this->record(organisation: 'org-b', data: ['title' => 'x']);
		$other->setUuid('rec-2');
		$this->assertTrue(
			$this->handler->hasPermission(
				ask: (new PermissionAsk(schema: $schema, action: 'update'))
					->askedBy(userId: 'alice', objectOwner: 'bob')
					->about(object: $other, register: null)
			)
		);

	}//end testAConditionalDenyReadsTheRecordsOwnOrganisation()

	/**
	 * Data that names metadata other than the organisation, against the rule it tries to satisfy.
	 *
	 * @return array<string, array{0: string, 1: mixed, 2: array<string, mixed>}>
	 */
	public static function forgedMetadata(): array {
		return [
			'_owner from @self'     => ['_owner', '$userId', ['@self' => ['owner' => 'alice']]],
			'_owner from the body'  => ['_owner', '$userId', ['_owner' => 'alice']],
			'_schema from @self'    => ['_schema', '7', ['@self' => ['schema' => '7']]],
			'_register in the body' => ['_register', '3', ['_register' => '3']],
			'_published from @self' => ['_published', true, ['@self' => ['published' => true]]],
		];

	}//end forgedMetadata()

	/**
	 * A rule on the record's owner, schema or register is not satisfied by the record's data.
	 *
	 * @param string               $field The metadata field the rule matches on.
	 * @param mixed                $value The value the rule wants.
	 * @param array<string, mixed> $data  The record's data.
	 *
	 * @return void
	 */
	#[DataProvider('forgedMetadata')]
	public function testTheRecordsDataDoesNotStandInForItsMetadata(string $field, mixed $value, array $data): void {
		$schema = $this->schemaWith(authorization: ['read' => ['editors'], 'update' => [['group' => 'editors', 'match' => [$field => $value]]]]);
		$record = $this->record(organisation: 'org-b', data: $data);
		$record->setUuid('rec-meta-' . md5(serialize($data)));

		$this->assertFalse(
			$this->handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'update'))->askedBy(userId: 'alice', objectOwner: 'bob')->about(object: $record, register: null)),
			'the data answered ' . $field
		);

	}//end testTheRecordsDataDoesNotStandInForItsMetadata()

	/**
	 * The record's own owner, schema and register answer a rule on them.
	 *
	 * @return void
	 */
	public function testTheRecordsOwnMetadataAnswers(): void {
		foreach (['_owner' => '$userId', '_schema' => '7', '_register' => '3'] as $field => $value) {
			$schema = $this->schemaWith(authorization: ['read' => ['editors'], 'update' => [['group' => 'editors', 'match' => [$field => $value]]]]);
			$record = $this->record(organisation: 'org-b', data: ['title' => 'x', '@self' => ['owner' => 'bob', 'schema' => '8', 'register' => '4']]);
			$record->setUuid('rec-own-' . $field);
			$record->setOwner('carol');
			$record->setSchema('7');
			$record->setRegister('3');
			if ($field === '_owner') {
				$record->setOwner('alice');
			}

			$this->assertTrue(
				$this->handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'update'))->askedBy(userId: 'alice', objectOwner: 'carol')->about(object: $record, register: null)),
				'the record did not answer ' . $field
			);
		}

	}//end testTheRecordsOwnMetadataAnswers()

	/**
	 * A four-eyes deny on `_owner` bites the record's owner, whatever its data says.
	 *
	 * @return void
	 */
	public function testAConditionalDenyOnTheOwnerReadsTheRecordsOwner(): void {
		$schema = $this->schemaWith(
			authorization: [
				'read'   => ['editors'],
				'update' => ['editors'],
				'deny'   => ['update' => [['group' => 'editors', 'match' => ['_owner' => '$userId']]]],
			]
		);

		$own = $this->record(organisation: 'org-b', data: ['title' => 'x', '@self' => ['owner' => 'bob'], '_owner' => 'bob']);
		$own->setUuid('rec-four-eyes');
		$own->setOwner('alice');
		$this->assertFalse(
			$this->handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'update'))->askedBy(userId: 'alice', objectOwner: 'alice')->about(object: $own, register: null))
		);

		$other = $this->record(organisation: 'org-b', data: ['title' => 'x', '@self' => ['owner' => 'alice'], '_owner' => 'alice']);
		$other->setUuid('rec-four-eyes-other');
		$this->assertTrue(
			$this->handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'update'))->askedBy(userId: 'alice', objectOwner: 'bob')->about(object: $other, register: null))
		);

	}//end testAConditionalDenyOnTheOwnerReadsTheRecordsOwner()

	/**
	 * A schema with the given authorization block.
	 *
	 * @param array<string, mixed> $authorization The block.
	 *
	 * @return Schema
	 */
	private function schemaWith(array $authorization): Schema {
		$schema = new Schema();
		$schema->setId(94);
		$schema->setTitle('Metadata');
		$schema->setAuthorization($authorization);

		return $schema;

	}//end schemaWith()

	/**
	 * A schema whose `editors` may update the records of `org-a`.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(91);
		$schema->setTitle('Guarded');
		$schema->setAuthorization(
			[
				'read'   => ['editors'],
				'update' => [['group' => 'editors', 'match' => ['_organisation' => 'org-a']]],
			]
		);

		return $schema;

	}//end schema()

	/**
	 * A record of the given organisation with the given data.
	 *
	 * @param string               $organisation The record's organisation.
	 * @param array<string, mixed> $data         The record's data.
	 *
	 * @return ObjectEntity
	 */
	private function record(string $organisation, array $data): ObjectEntity {
		$record = new ObjectEntity();
		$record->setUuid('rec-1');
		$record->setOrganisation($organisation);
		$record->setOwner('bob');
		$record->setObject($data);

		return $record;

	}//end record()
}//end class

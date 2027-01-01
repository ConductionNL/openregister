<?php

/**
 * PermissionHandler and a schema's confidentiality block: a single-object read
 * below clearance and before release is refused, on top of the schema rules.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\ConditionUserResolvers;
use OCA\OpenRegister\Service\OperatorEvaluator;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementMode;
use OCA\OpenRegister\Service\Rbac\DenyEntryMatcher;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-read-access-to-a-classified-object-must-require-tier-clearance-or-a-met-release-condition
 */
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RoleBlockExpander::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DenialQuestion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantConstraints::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyQuestion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AnnotationVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityRule::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConditionMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConditionUserResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Service\OperatorEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ComparableInstants::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UndeclaredPropertyConditions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\AuthorizationBlock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UndecidablePosture::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NestedMatchPath::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadAsk::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityProperties::class)]
class PermissionHandlerConfidentialityTest extends TestCase {

	/**
	 * A distinct schema id per schema, so the per-request memo never answers for another.
	 *
	 * @var integer
	 */
	private int $schemaCounter = 4600;

	/**
	 * A distinct uuid per object.
	 *
	 * @var integer
	 */
	private int $objectCounter = 0;

		private function handlerFor(?string $userId, array $groups = []): PermissionHandler {
		$user = null;
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
			$user->method('getDisplayName')->willReturn($userId);
		}

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$userSession->method('isLoggedIn')->willReturn($user !== null);

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturn($user);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);
		// Nextcloud's own administrator check, as it answers inside allowed_admin_ranges.
		$groupManager->method('isAdmin')->willReturn(in_array('admin', $groups, true));

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturn(false);
		$appConfig->method('getValueString')->willReturn(DenyEnforcementMode::MODE_ENFORCING);

		$logger = new NullLogger();

		return PermissionHandlerFactory::create(
			$userSession,
			$userManager,
			$groupManager,
			$this->createMock(SchemaMapper::class),
			$this->createMock(MagicMapper::class),
			new ConditionMatcher(new ConditionUserResolvers($userSession), $this->createMock(ContainerInterface::class), new OperatorEvaluator($logger), $logger),
			$appConfig,
			$logger,
			$this->container(),
			null,
			new ObjectScopeResolver(),
			null,
			new DenyResolver(new DenyEntryMatcher()),
			new DenyEnforcementMode($appConfig, $logger)
		);
	}//end handlerFor()

	/**
	 * A container answering with one register.
	 *
	 * @return ContainerInterface
	 */
	private function container(): ContainerInterface {
		$register = new Register();
		$register->setId(9);
		$register->setSlug('documenten');

		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('getFirstRegisterWithSchema')->willReturn(9);
		$registerMapper->method('find')->willReturn($register);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($registerMapper): mixed {
				if ($id === RegisterMapperInterface::class) {
					return $registerMapper;
				}

				throw new \RuntimeException(sprintf('nothing registered for %s', $id));
			}
		);

		return $container;
	}//end container()

	/**
	 * A besluit schema whose read rule names these principals, with or without the confidentiality block.
	 *
	 * @param array<int, string> $readers    Who the schema lets read.
	 * @param bool               $classified Whether the schema declares the block.
	 *
	 * @return Schema
	 */
	private function schema(array $readers, bool $classified = true): Schema {
		$this->schemaCounter++;

		$schema = new Schema();
		$schema->setId($this->schemaCounter);
		$schema->setTitle('Besluit');
		$schema->setSlug('besluit');
		$schema->setProperties(
			[
				'confidentialityTier' => ['type' => 'string'],
				'confidentialityReleaseUntil' => ['type' => 'string', 'format' => 'date-time'],
			]
		);
		$schema->setAuthorization(['read' => $readers]);
		if ($classified === true) {
			$schema->setConfiguration(
				[
					'x-openregister-confidentiality' => [
						'tiers' => ['public', 'confidential'],
						'tierProperty' => 'confidentialityTier',
						'releaseAtProperty' => 'confidentialityReleaseUntil',
						'clearance' => ['confidential' => 'raadsleden'],
					],
				]
			);
		}

		return $schema;
	}//end schema()

	/**
	 * A besluit at a tier, optionally with a release moment, owned by bea unless said otherwise.
	 *
	 * @param string      $tier      The tier.
	 * @param string|null $releaseAt The release moment.
	 * @param string      $owner     The owner.
	 *
	 * @return ObjectEntity
	 */
	private function besluit(string $tier, ?string $releaseAt = null, string $owner = 'bea'): ObjectEntity {
		$this->objectCounter++;

		$data = ['confidentialityTier' => $tier];
		if ($releaseAt !== null) {
			$data['confidentialityReleaseUntil'] = $releaseAt;
		}

		$object = new ObjectEntity();
		$object->setUuid(sprintf('88888888-4444-5555-6666-%012d', $this->objectCounter));
		$object->setObject($data);
		$object->setOwner($owner);

		return $object;
	}//end besluit()

	/**
	 * The schema grants read, yet a confidential besluit is refused below clearance; a public one is not.
	 *
	 * @return void
	 */
	public function testReadBelowClearanceIsRefusedDespiteTheSchemaGrant(): void {
		$handler = $this->handlerFor(userId: 'pieter', groups: ['staff']);
		$schema = $this->schema(readers: ['staff', 'raadsleden']);

		$this->assertFalse($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'pieter', objectOwner: null)->about(object: $this->besluit('confidential'), register: null)));
		$this->assertTrue($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'pieter', objectOwner: null)->about(object: $this->besluit('public'), register: null)));
		// A question about the schema, not one object, is the list path's to answer.
		$this->assertTrue($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'pieter', objectOwner: null)));
	}//end testReadBelowClearanceIsRefusedDespiteTheSchemaGrant()

	/**
	 * A past release admits the caller below clearance; a future one does not.
	 *
	 * @return void
	 */
	public function testAPastReleaseAdmitsAndAFutureOneDoesNot(): void {
		$handler = $this->handlerFor(userId: 'pieter', groups: ['staff']);
		$schema = $this->schema(readers: ['staff']);

		$this->assertTrue($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'pieter', objectOwner: null)->about(object: $this->besluit('confidential', '2020-01-01T00:00:00+00:00'), register: null)));
		$this->assertFalse($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'pieter', objectOwner: null)->about(object: $this->besluit('confidential', '2099-01-01T00:00:00+00:00'), register: null)));
	}//end testAPastReleaseAdmitsAndAFutureOneDoesNot()

	/**
	 * The cleared caller, the owner and the administrator read the confidential besluit.
	 *
	 * @return void
	 */
	public function testClearanceOwnerAndAdministratorRead(): void {
		$schema = $this->schema(readers: ['staff', 'raadsleden']);

		$this->assertTrue($this->handlerFor(userId: 'jan', groups: ['raadsleden'])->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'jan', objectOwner: null)->about(object: $this->besluit('confidential'), register: null)));
		$this->assertTrue($this->handlerFor(userId: 'pieter', groups: ['staff'])->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'pieter', objectOwner: null)->about(object: $this->besluit('confidential', null, 'pieter'), register: null)));
		$this->assertTrue($this->handlerFor(userId: 'beheer', groups: ['admin'])->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'beheer', objectOwner: null)->about(object: $this->besluit('confidential'), register: null)));
	}//end testClearanceOwnerAndAdministratorRead()

	/**
	 * Clearance does not stand in for the schema's own rules: a cleared caller the schema does not let read is still refused.
	 *
	 * @return void
	 */
	public function testClearanceDoesNotGrantWhatTheSchemaRefuses(): void {
		$handler = $this->handlerFor(userId: 'jan', groups: ['raadsleden']);

		$this->assertFalse($handler->hasPermission(ask: (new PermissionAsk(schema: $this->schema(readers: ['staff']), action: 'read'))->askedBy(userId: 'jan', objectOwner: null)->about(object: $this->besluit('confidential'), register: null)));
	}//end testClearanceDoesNotGrantWhatTheSchemaRefuses()

	/**
	 * A schema without the block reads as it always did.
	 *
	 * @return void
	 */
	public function testASchemaWithoutTheBlockIsUnchanged(): void {
		$handler = $this->handlerFor(userId: 'pieter', groups: ['staff']);

		$this->assertTrue($handler->hasPermission(ask: (new PermissionAsk(schema: $this->schema(readers: ['staff'], classified: false), action: 'read'))->askedBy(userId: 'pieter', objectOwner: null)->about(object: $this->besluit('confidential'), register: null)));
	}//end testASchemaWithoutTheBlockIsUnchanged()
}//end class

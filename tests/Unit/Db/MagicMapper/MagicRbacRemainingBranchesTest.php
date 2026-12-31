<?php

/**
 * The last branches of the access filter that no other test ran.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;
use OCA\OpenRegister\Db\MagicMapper\RbacAccessCall;
use OCA\OpenRegister\Db\MagicMapper\RbacFilterCall;
use OCA\OpenRegister\Db\MagicMapper\RbacPermissionAsk;
use OCA\OpenRegister\Db\MagicMapper\RbacResolvers;
use OCA\OpenRegister\Db\MagicMapper\TokenCeiling;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\AuthorizationUnresolvableException;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Rbac\ClassificationScale;
use OCA\OpenRegister\Service\Rbac\DenyEntryMatcher;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolverInterface;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrantNarrower;
use OCA\OpenRegister\Service\Rbac\TokenGrantReach;
use OCA\OpenRegister\Service\Rbac\TokenGrantSource;
use OCA\OpenRegister\Service\Rbac\TokenGrantTarget;
use OCA\OpenRegister\Service\Rbac\TokenGrantTerms;
use OCA\OpenRegister\Service\Rbac\TokenGrantUse;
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
use Psr\Log\NullLogger;

/**
 * The last branches of the access filter: an injected per-object grant resolver, a schema
 * without rules, the scale narrowing an undecidable-open result, and a bound administrator
 * without a clearance group.
 *
 * Each test reads as a web request (`isCommandLine()` answers false).
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TokenCeiling::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacFilterCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacOperatorTerm::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacPermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacPermissionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AnnotationVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\AuthorizationBlock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityRule::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationColumn::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationLimits::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationListTerm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearances::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationScale::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClearanceResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantedRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacFallbacks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrant::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantReach::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantTerms::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantUse::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenNarrowing::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ReadRuleTenancy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UndecidablePosture::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NestedMatchPath::class)]
#[UsesClass(\OCA\OpenRegister\Exception\AuthorizationUnresolvableException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearanceRules::class)]
final class MagicRbacRemainingBranchesTest extends TestCase {

	/**
	 * A handler read as a web request, for the given caller.
	 *
	 * @param string|null                       $userId    The caller, null for anonymous.
	 * @param array<string>                     $groups    Its groups.
	 * @param ObjectGrantResolverInterface|null $grants    The injected per-object grant resolver.
	 * @param ContainerInterface|null           $container The container, a stand-in answering the permission handler when null.
	 * @param bool                              $unresolvable Whether resolving the authorization fails.
	 * @param array<string, mixed>|null         $inherited    The block resolved for a schema without its own (its register's).
	 *
	 * @return MagicRbacHandler The handler.
	 */
	private function handler(
		?string $userId,
		array $groups = [],
		?ObjectGrantResolverInterface $grants = null,
		?ContainerInterface $container = null,
		bool $unresolvable = false,
		?array $inherited = null
	): MagicRbacHandler {
		$userSession  = $this->createMock(IUserSession::class);
		$groupManager = $this->createMock(IGroupManager::class);
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
			$userSession->method('getUser')->willReturn($user);
			$groupManager->method('getUserGroupIds')->willReturn($groups);
			$groupManager->method('isAdmin')->willReturn(in_array('admin', $groups, true));
		}

		$matcher = $this->createMock(ConditionMatcher::class);
		$matcher->method('resolveDynamicValue')->willReturnArgument(0);
		$matcher->method('namesUnknownMetadata')->willReturn(false);

		if ($container === null) {
			$permissionHandler = $this->createMock(PermissionHandlerInterface::class);
			$permissionHandler->method('resolveAuthorization')->willReturnCallback(
				static fn (Schema $schema): ?array => $unresolvable === true
					? throw new AuthorizationUnresolvableException('group lookup failed')
					: ($inherited ?? $schema->getAuthorization())
			);
			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->willReturn($permissionHandler);
		}

		return new class (
			identity: new MagicMapperIdentity(userSession: $userSession, groupManager: $groupManager, userManager: $this->createMock(IUserManager::class)),
			settings: new MagicRbacSettings(appConfig: $this->createMock(IAppConfig::class)),
			support: new MagicRbacSupport(conditionMatcher: $matcher, container: $container, logger: new NullLogger()),
			resolvers: new RbacResolvers(objectGrantResolver: $grants, denyResolver: new DenyResolver(new DenyEntryMatcher()), tokenGrantSource: new TokenGrantSource())
		) extends MagicRbacHandler {
			/**
			 * A web request, not the command line.
			 *
			 * @return bool False.
			 */
			protected function isCommandLine(): bool {
				return false;
			}//end isCommandLine()
		};
	}//end handler()

	/**
	 * A schema `zaak` with the given authorization and configuration.
	 *
	 * @param array<string, mixed> $authorization The authorization block.
	 * @param array<string, mixed> $configuration The schema configuration.
	 *
	 * @return Schema The schema.
	 */
	private static function zaak(array $authorization, array $configuration = []): Schema {
		$schema = new Schema();
		$schema->setId(3);
		$schema->setSlug('zaak');
		$schema->setProperties(['vertrouwelijkheidaanduiding' => ['type' => 'string']]);
		$schema->setAuthorization($authorization);
		$schema->setConfiguration($configuration);

		return $schema;
	}//end zaak()

	/**
	 * A four-level scale that binds administrators to their group clearance, with a public ceiling at `intern`.
	 *
	 * @return array<string, mixed> The configuration entry.
	 */
	private static function boundScale(): array {
		return [
			ClassificationScale::ANNOTATION => [
				'property' => 'vertrouwelijkheidaanduiding',
				'levels' => ['openbaar', 'intern', 'vertrouwelijk', 'geheim'],
				'clearances' => [['group' => 'juristen', 'level' => 'geheim'], ['group' => 'medewerkers', 'level' => 'intern']],
				'default' => 'openbaar',
				'ceilings' => [['scope' => 'public', 'atOrAbove' => 'intern']],
				ClassificationScale::ADMINISTRATOR_CLEARANCE => 'groups',
			],
		];
	}//end boundScale()

	/**
	 * The injected grant resolver answers; the container is not asked for one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function testTheInjectedGrantResolverAnswersWithoutTheContainer(): void {
		$grants = $this->createMock(ObjectGrantResolverInterface::class);
		$grants->expects($this->once())->method('hasAnyGrant')->with('pieter')->willReturn(true);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$this->assertTrue($this->handler('pieter', ['medewerkers'], $grants, $container)->currentCallerHoldsObjectGrants());
	}//end testTheInjectedGrantResolverAnswersWithoutTheContainer()

	/**
	 * A schema that declares no rules admits a signed-in caller; one whose rules name another group does not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function testASchemaWithoutRulesAdmitsASignedInCaller(): void {
		$this->assertTrue($this->handler('pieter', ['medewerkers'])->callerQualifiesForAction(self::zaak([])));
		$this->assertFalse($this->handler('pieter', ['medewerkers'])->callerQualifiesForAction(self::zaak(['read' => ['juristen']])));
		$this->assertFalse(
			$this->handler('pieter', ['medewerkers'])->callerQualifiesForAction(self::zaak(['read' => 'medewerkers'])),
			'rules that are not a list admit nobody'
		);
	}//end testASchemaWithoutRulesAdmitsASignedInCaller()

	/**
	 * A register's `public` read rule lets an anonymous caller see the org-less rows of a schema
	 * without its own block, but not a signed-in caller the schema does not let inherit `public`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-register-level-authorization-cascade
	 */
	public function testARegistersPublicRuleAdmitsOrganisationlessRowsOnlyToWhoQualifies(): void {
		$schema = self::zaak([]);

		$this->assertTrue($this->handler(null, inherited: ['read' => ['public']])->admitsOrganisationlessRowsThroughCascade($schema));
		$this->assertFalse($this->handler('pieter', ['medewerkers'], inherited: ['read' => ['public']])->admitsOrganisationlessRowsThroughCascade($schema));
		$this->assertTrue(
			$this->handler('pieter', ['medewerkers'], inherited: ['read' => ['medewerkers']])->admitsOrganisationlessRowsThroughCascade($schema),
			'a group the caller is in reads every row'
		);
	}//end testARegistersPublicRuleAdmitsOrganisationlessRowsOnlyToWhoQualifies()

	/**
	 * A marked rule without a match takes its holder across organisations; when the schema's
	 * block cannot be resolved it holds no such rule, and the organisation filter stays on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-multi-tenancy-integration-with-scopes
	 */
	public function testAnUnresolvableBlockTakesNobodyAcrossOrganisations(): void {
		$schema = self::zaak(['read' => [['group' => 'medewerkers', 'crossOrganisation' => true]]]);

		$this->assertTrue($this->handler('pieter', ['medewerkers'])->hasConditionalRulesBypassingMultitenancy($schema));
		$this->assertFalse($this->handler('pieter', ['medewerkers'], unresolvable: true)->hasConditionalRulesBypassingMultitenancy($schema));
	}//end testAnUnresolvableBlockTakesNobodyAcrossOrganisations()

	/**
	 * A schema that opens up when its authorization cannot be resolved (`onUndecidable: open`)
	 * still holds the caller to its clearance: the open result becomes the one level term.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-read-above-a-callers-clearance-is-refused-on-both-layers
	 */
	public function testAnUndecidableOpenResultIsNarrowedToTheCallersLevels(): void {
		$open = ['read' => ['medewerkers'], 'onUndecidable' => 'open'];

		$this->assertSame(
			['bypass' => false, 'conditions' => ["(`vertrouwelijkheidaanduiding` IN ('openbaar', 'intern'))"]],
			$this->handler('pieter', ['medewerkers'], unresolvable: true)->buildRbacConditionsSql(new RbacAccessCall(schema: self::zaak($open, self::boundScale())))
		);
		$this->assertSame(
			['bypass' => true, 'conditions' => []],
			$this->handler('pieter', ['medewerkers'], unresolvable: true)->buildRbacConditionsSql(new RbacAccessCall(schema: self::zaak($open))),
			'without a scale the open posture reads everything'
		);
	}//end testAnUndecidableOpenResultIsNarrowedToTheCallersLevels()

	/**
	 * A bound administrator without a clearance group is held to the default level, on the
	 * bypass and on the unscoped read; a clearance group lifts it to that group's level.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
	 */
	public function testABoundAdministratorWithoutAClearanceIsHeldToTheDefaultLevel(): void {
		$schema = self::zaak(['read' => ['medewerkers']], self::boundScale());

		$this->assertSame(
			['bypass' => false, 'conditions' => ["`vertrouwelijkheidaanduiding` IN ('openbaar')"]],
			$this->handler('root', ['admin'])->buildRbacConditionsSql(new RbacAccessCall(schema: $schema))
		);
		$this->assertSame("`vertrouwelijkheidaanduiding` IN ('openbaar')", $this->handler('root', ['admin'])->administratorClassificationSql(new RbacAccessCall(schema: $schema)));
		$this->assertSame(
			"`vertrouwelijkheidaanduiding` IN ('openbaar', 'intern')",
			$this->handler('root', ['admin', 'medewerkers'])->administratorClassificationSql(new RbacAccessCall(schema: $schema))
		);
	}//end testABoundAdministratorWithoutAClearanceIsHeldToTheDefaultLevel()
}//end class

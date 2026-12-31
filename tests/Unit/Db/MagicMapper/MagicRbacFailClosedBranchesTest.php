<?php

/**
 * The fail-closed branches of the SQL access filter that no other test reached.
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
use OCA\OpenRegister\Db\MagicMapper\RbacRowPredicate;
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
 * The fail-closed branches of the SQL access filter: a token's ceiling on the query-builder path,
 * an unresolvable authorization under a token, and the classification and confidentiality clamps.
 *
 * Each test reads as a web request (`isCommandLine()` answers false), so a caller without a
 * session is anonymous and not the trusted system.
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
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NestedMatchPath::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacRowPredicate::class)]
#[UsesClass(\OCA\OpenRegister\Exception\AuthorizationUnresolvableException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityProperties::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearanceRules::class)]
final class MagicRbacFailClosedBranchesTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * A confidentiality block that names no tier property, which the validator refuses.
	 */
	private const NO_TIER_PROPERTY = ['x-openregister-confidentiality' => ['tiers' => ['public', 'confidential']]];

	/**
	 * A handler read as a web request, for the given caller, token and authorization outcome.
	 *
	 * @param string|null     $userId       The caller, null for anonymous.
	 * @param array<string>   $groups       Its groups.
	 * @param TokenGrant|null $grant        The token grant the request carries.
	 * @param bool            $unresolvable Whether resolving the authorization fails.
	 *
	 * @return MagicRbacHandler The handler.
	 */
	private function handler(?string $userId, array $groups = [], ?TokenGrant $grant = null, bool $unresolvable = false): MagicRbacHandler {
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
		$matcher->method('objectMatchesConditions')->willReturnCallback(
			static fn (array $object, array $match): bool => array_intersect_assoc($match, $object) === $match
		);

		// The permission handler resolves the asked schema's own block, narrowed by the grant when one is bound.
		$permissionHandler = $this->createMock(PermissionHandlerInterface::class);
		if ($unresolvable === true) {
			$permissionHandler->method('resolveAuthorization')->willThrowException(new AuthorizationUnresolvableException('group lookup failed'));
		} else {
			$permissionHandler->method('resolveAuthorization')->willReturnCallback(
				static function (Schema $schema) use ($grant): ?array {
					if ($grant === null) {
						return $schema->getAuthorization();
					}

					return (new TokenGrantNarrower())->narrow(
						authorization: $schema->getAuthorization(),
						use: new TokenGrantUse(grant: $grant, target: new TokenGrantTarget(schemaSlug: 'zaak', registerSlug: 'zaken'))
					);
				}
			);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($permissionHandler);

		$source = new TokenGrantSource();
		$source->bind(grant: $grant);

		return new class (
			identity: new MagicMapperIdentity(userSession: $userSession, groupManager: $groupManager, userManager: $this->createMock(IUserManager::class)),
			settings: new MagicRbacSettings(appConfig: $this->createMock(IAppConfig::class)),
			support: new MagicRbacSupport(conditionMatcher: $matcher, container: $container, logger: new NullLogger()),
			resolvers: new RbacResolvers(denyResolver: new DenyResolver(new DenyEntryMatcher()), tokenGrantSource: $source)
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
	 * A supplier's grant: read on `zaak`, its own rows only.
	 *
	 * @return TokenGrant The grant.
	 */
	private static function grant(): TokenGrant {
		return new TokenGrant(
			verbs: ['read'],
			reach: new TokenGrantReach(schemas: ['zaak'], match: ['leverancier' => TokenGrantNarrower::TOKEN_SUBJECT]),
			terms: new TokenGrantTerms(expiresAt: new DateTimeImmutable('+1 year')),
			tokenId: 'lev-42'
		);
	}//end grant()

	/**
	 * A schema `zaak` readable by `medewerkers`, with the given configuration.
	 *
	 * @param array<string, mixed> $configuration The schema configuration.
	 *
	 * @return Schema The schema.
	 */
	private static function zaak(array $configuration = []): Schema {
		$schema = new Schema();
		$schema->setId(3);
		$schema->setSlug('zaak');
		$schema->setProperties(['leverancier' => ['type' => 'string'], 'vertrouwelijkheidaanduiding' => ['type' => 'string'], 'tier' => ['type' => 'string']]);
		$schema->setAuthorization(['read' => ['medewerkers']]);
		$schema->setConfiguration($configuration);

		return $schema;
	}//end zaak()

	/**
	 * A four-level classification scale with a public ceiling.
	 *
	 * @param array<string, mixed> $extra   Extra keys of the block.
	 * @param string               $ceiling The level the public ceiling starts at.
	 *
	 * @return array<string, mixed> The configuration entry.
	 */
	private static function scale(array $extra = [], string $ceiling = 'vertrouwelijk'): array {
		return [
			ClassificationScale::ANNOTATION => [
				'property' => 'vertrouwelijkheidaanduiding',
				'levels' => ['openbaar', 'intern', 'vertrouwelijk', 'geheim'],
				'clearances' => [['group' => 'juristen', 'level' => 'geheim'], ['group' => 'medewerkers', 'level' => 'intern']],
				'default' => 'openbaar',
				'ceilings' => [['scope' => 'public', 'atOrAbove' => $ceiling]],
			] + $extra,
		];
	}//end scale()

	/**
	 * A one-object read of a supplier's row of `zaak`.
	 *
	 * @param string $leverancier The row's supplier.
	 *
	 * @return RbacPermissionAsk The question.
	 */
	private static function ask(string $leverancier): RbacPermissionAsk {
		return new RbacPermissionAsk(schema: self::zaak(), action: 'read', objectOwner: null, objectData: ['leverancier' => $leverancier]);
	}//end ask()

	/**
	 * The query-builder calls of one filter application, without the builder's tag.
	 *
	 * @param MagicRbacHandler $handler  The handler.
	 * @param Schema           $schema   The schema.
	 * @param bool             $unscoped Whether the read skips the rules (`_rbac: false`).
	 *
	 * @return array<int, string> The calls made on the query.
	 */
	private function filtered(MagicRbacHandler $handler, Schema $schema, bool $unscoped = false): array {
		$this->queryLog = [];
		$call = new RbacFilterCall(qb: $this->recordingBuilder(), schema: $schema);
		if ($unscoped === true) {
			$handler->applyAdministratorClassification($call);
		} else {
			$handler->applyRbacFilters($call);
		}

		return array_map(static fn (string $line): string => (string) preg_replace('/^#\d+ /', '', $line), $this->queryLog);
	}//end filtered()

	/**
	 * The log is the deny-all clamp (`1 = 0` as two parameters) and nothing more.
	 *
	 * @param array<int, string> $log The log.
	 *
	 * @return void
	 */
	private function assertDeniesAllAndStops(array $log): void {
		$this->assertCount(4, $log, implode("\n", $log));
		$this->assertMatchesRegularExpression('/^param :p\d+ = 1, /', $log[0]);
		$this->assertMatchesRegularExpression('/^param :p\d+ = 0, /', $log[1]);
		$this->assertStringStartsWith('andWhere(eq(', $log[3]);
	}//end assertDeniesAllAndStops()

	/**
	 * A schema anyone may read, so only the block under test can keep an anonymous caller out.
	 *
	 * @param array<string, mixed> $configuration The schema configuration.
	 *
	 * @return Schema The schema.
	 */
	private static function publicZaak(array $configuration): Schema {
		$schema = self::zaak($configuration);
		$schema->setAuthorization(['read' => ['public']]);

		return $schema;
	}//end publicZaak()

	/**
	 * An administrator holding a supplier's token lists only that supplier's rows on the query-builder path too.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function testATokenCeilingBindsTheAdministratorsQueryBuilderList(): void {
		$this->assertSame(["andWhere(t.`leverancier` = 'lev-42')"], $this->filtered($this->handler('root', ['admin'], self::grant()), self::zaak()));
		$this->assertSame([], $this->filtered($this->handler('root', ['admin']), self::zaak()), 'without a token the administrator keeps the bypass');
	}//end testATokenCeilingBindsTheAdministratorsQueryBuilderList()

	/**
	 * A read that skips the rules still meets the token's ceiling on the query-builder path.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function testATokenCeilingBindsAnUnscopedAdministratorRead(): void {
		$this->assertSame(["andWhere(t.`leverancier` = 'lev-42')"], $this->filtered($this->handler('root', ['admin'], self::grant()), self::zaak(), true));
		$this->assertSame([], $this->filtered($this->handler('root', ['admin']), self::zaak(), true));
	}//end testATokenCeilingBindsAnUnscopedAdministratorRead()

	/**
	 * With a token bound, an authorization that cannot be resolved reaches no row and refuses every object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function testUnderATokenAnUnresolvableAuthorizationReachesNoRow(): void {
		$handler = $this->handler('root', ['admin'], self::grant(), unresolvable: true);

		$this->assertSame('(' . TokenCeiling::NONE . ')', (new RbacRowPredicate($handler))->forCall(new RbacAccessCall(schema: self::zaak())));
		$this->assertSame(['andWhere(' . TokenCeiling::NONE . ')'], $this->filtered($handler, self::zaak()));
		$this->assertFalse($handler->hasPermission(ask: self::ask('lev-42')), 'not even the supplier\'s own row');
		$this->assertTrue($this->handler('root', ['admin'], self::grant())->hasPermission(ask: self::ask('lev-42')));
	}//end testUnderATokenAnUnresolvableAuthorizationReachesNoRow()

	/**
	 * A bound administrator's read that skips the rules meets both the scale and the token, each in its own term.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
	 */
	public function testABoundAdministratorsUnscopedReadMeetsTheScaleAndTheCeiling(): void {
		$schema = self::zaak(self::scale([ClassificationScale::ADMINISTRATOR_CLEARANCE => 'groups']));

		$this->assertSame(
			"(`vertrouwelijkheidaanduiding` IN ('openbaar', 'intern')) AND (`leverancier` = 'lev-42')",
			$this->handler('root', ['admin', 'medewerkers'], self::grant())->administratorClassificationSql(new RbacAccessCall(schema: $schema))
		);
	}//end testABoundAdministratorsUnscopedReadMeetsTheScaleAndTheCeiling()

	/**
	 * An anonymous list above a ceiling that admits no label is clamped to nothing on the query-builder path, and nothing else is added.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-read-above-a-callers-clearance-is-refused-on-both-layers
	 */
	public function testAnAnonymousListAdmittingNoLabelIsClampedOnTheQueryBuilderPath(): void {
		$schema = self::publicZaak(self::scale([], 'openbaar'));

		$this->assertDeniesAllAndStops($this->filtered($this->handler(null), $schema));
		$this->assertSame('1 = 0', (new RbacRowPredicate($this->handler(null)))->forCall(new RbacAccessCall(schema: $schema)));
		$this->assertSame(
			[],
			preg_grep('/^param :p\d+ = 0, /', $this->filtered($this->handler(null), self::publicZaak([]))),
			'the public schema itself lets the anonymous list through'
		);
	}//end testAnAnonymousListAdmittingNoLabelIsClampedOnTheQueryBuilderPath()

	/**
	 * A confidentiality block that names no tier property fails closed: an anonymous caller lists nothing on either path.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-a-malformed-confidentiality-annotation-must-fail-closed-not-silently-permit-access
	 */
	public function testABlockWithoutATierPropertyLeavesAnAnonymousCallerNothing(): void {
		$schema = self::publicZaak(self::NO_TIER_PROPERTY);

		$this->assertDeniesAllAndStops($this->filtered($this->handler(null), $schema));
		$this->assertSame('1 = 0', (new RbacRowPredicate($this->handler(null)))->forCall(new RbacAccessCall(schema: $schema)));
		$this->assertSame(['bypass' => false, 'conditions' => []], $this->handler(null)->buildRbacConditionsSql(new RbacAccessCall(schema: $schema)));
	}//end testABlockWithoutATierPropertyLeavesAnAnonymousCallerNothing()

	/**
	 * Under such a block a signed-in caller keeps only the rows it owns, ahead of the schema's own rules.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-a-malformed-confidentiality-annotation-must-fail-closed-not-silently-permit-access
	 */
	public function testABlockWithoutATierPropertyLeavesASignedInCallerItsOwnRows(): void {
		$log = $this->filtered($this->handler('pieter', ['medewerkers']), self::zaak(self::NO_TIER_PROPERTY));

		$this->assertSame(
			"andWhere(((t._owner = 'pieter') OR ((JSON_UNQUOTE(JSON_EXTRACT(t._authorization, '\$.ownerGroup')) IN ('medewerkers')))))",
			$log[0]
		);
	}//end testABlockWithoutATierPropertyLeavesASignedInCallerItsOwnRows()
}//end class

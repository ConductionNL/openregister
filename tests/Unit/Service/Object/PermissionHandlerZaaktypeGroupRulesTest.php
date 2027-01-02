<?php

/**
 * The rbac-zaaktype group-rule scenarios, answered by PermissionHandler.
 *
 * Each schema stands for one zaaktype. These cases run the real group-rule
 * evaluation, the real condition matcher and the register cascade, with only the
 * Nextcloud user, session and group lookups and the register mapper mocked. Every
 * test uses the schemas, groups and users the spec names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\ConditionUserResolvers;
use OCA\OpenRegister\Service\OperatorEvaluator;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use OCA\OpenRegister\Service\Object\PermissionHandler;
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
 * Per-zaaktype group rules: read-only, full CRUD, split read and write, several
 * groups per action, per-zaaktype roles, a shared group, a union of role groups,
 * clearance by group and the register default.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Authorization\AuthorizationBlock::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ConditionMatcher::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ConditionUserResolvers::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\DenialQuestion::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleEntries::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheck::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDataServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\OperatorEvaluator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\GrantConstraints::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\GrantLookup::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\NestedMatchPath::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\UndecidablePosture::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\UndeclaredPropertyConditions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
class PermissionHandlerZaaktypeGroupRulesTest extends TestCase {
	/** The CRUD verbs a schema's authorization block names. */
	private const CRUD = ['create', 'read', 'update', 'delete'];

	private PermissionHandler $handler;

	/** The signed-in user's uid. */
	private string $uid = '';

	/**
	 * The signed-in user's groups.
	 *
	 * @var list<string>
	 */
	private array $groups = [];

	private int $nextSchemaId = 1;

	/** The register every schema here belongs to, null for none. */
	private ?Register $register = null;

	protected function setUp(): void {
		$userSession = $this->createMock(IUserSession::class);
		$userManager = $this->createMock(IUserManager::class);
		$groupManager = $this->createMock(IGroupManager::class);

		$userFor = function (): IUser {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($this->uid);
			$user->method('getDisplayName')->willReturn($this->uid);
			return $user;
		};
		$userSession->method('getUser')->willReturnCallback($userFor);
		$userManager->method('get')->willReturnCallback($userFor);
		$groupManager->method('getUserGroupIds')->willReturnCallback(fn (): array => $this->groups);
		$groupManager->method('isAdmin')->willReturn(false);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturn(true);

		// The register cascade reads the one register a test sets; nothing else is served.
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('getFirstRegisterWithSchema')->willReturnCallback(fn (): ?int => $this->register?->getId());
		$registerMapper->method('find')->willReturnCallback(fn (): ?Register => $this->register);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $class) use ($registerMapper) {
				if ($class === RegisterMapperInterface::class) {
					return $registerMapper;
				}

				throw new \RuntimeException('Not available: ' . $class);
			}
		);

		// A real matcher, so a rule's `match` clause is evaluated as in production.
		$logger = new NullLogger();
		$matcher = new ConditionMatcher(
			new ConditionUserResolvers($userSession),
			$container,
			new OperatorEvaluator(logger: $logger),
			$logger
		);

		$this->handler = PermissionHandlerFactory::create(
			$userSession,
			$userManager,
			$groupManager,
			$this->createMock(SchemaMapper::class),
			$this->createMock(MagicMapper::class),
			$matcher,
			$appConfig,
			$logger,
			$container
		);
	}

	/**
	 * Sign a user in with the given groups and forget earlier verdicts.
	 *
	 * @param string       $uid    The user.
	 * @param list<string> $groups Their Nextcloud groups.
	 */
	private function signIn(string $uid, array $groups): void {
		$this->uid = $uid;
		$this->groups = $groups;
		$this->handler->clearPermissionCache();
	}

	/**
	 * A schema (one zaaktype) with its own authorization block.
	 *
	 * @param string               $title         The zaaktype's schema title.
	 * @param array<string, mixed> $authorization The block.
	 */
	private function zaaktype(string $title, array $authorization): Schema {
		$schema = new Schema();
		$schema->setId($this->nextSchemaId++);
		$schema->setTitle($title);
		$schema->setAuthorization($authorization);
		return $schema;
	}

	/**
	 * Whether the signed-in user may do the action on the schema.
	 */
	private function may(Schema $schema, string $action): bool {
		return $this->handler->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: $action))->askedBy(userId: $this->uid, objectOwner: null)
		);
	}

	/**
	 * The verbs the signed-in user may use on the schema, in CRUD order.
	 *
	 * @return list<string>
	 */
	private function verbs(Schema $schema): array {
		return array_values(array_filter(self::CRUD, fn (string $verb): bool => $this->may($schema, $verb)));
	}

	/**
	 * A group holding only read on a zaaktype reads it and is refused create and update with a 403.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-define-read-only-access-for-a-group
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-define-read-only-access-for-a-group-on-a-specific-zaaktype
	 */
	public function testAReadOnlyGroupReadsAndIsRefusedCreateAndUpdate(): void {
		$bezwaarschriften = $this->zaaktype('Bezwaarschriften', [
			'read' => ['juridisch-team'],
			'create' => ['bezwaar-behandelaars'],
			'update' => ['bezwaar-behandelaars'],
		]);
		$this->signIn('jurist-1', ['juridisch-team']);

		$this->assertSame(['read'], $this->verbs($bezwaarschriften));

		foreach (['create', 'update'] as $verb) {
			try {
				$this->handler->checkPermission($bezwaarschriften, $verb, new PermissionCheckOptions(userId: 'jurist-1'));
				$this->fail("A read-only group was let $verb a bezwaarschrift");
			} catch (NotAuthorizedException $refusal) {
				$this->assertStringContainsString("does not have permission to '$verb'", $refusal->getMessage());
			}
		}

		// The read itself raises nothing.
		$this->handler->checkPermission($bezwaarschriften, 'read', new PermissionCheckOptions(userId: 'jurist-1'));
	}

	/**
	 * A group named on every CRUD verb may use all four.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-define-full-crud-access-for-a-group-on-a-zaaktype
	 */
	public function testAGroupNamedOnEveryVerbMayUseAllFour(): void {
		$vergunningen = $this->zaaktype('Vergunningen', [
			'read' => ['vth-behandelaars'],
			'create' => ['vth-behandelaars'],
			'update' => ['vth-behandelaars'],
			'delete' => ['vth-behandelaars'],
		]);

		$this->signIn('vth-1', ['vth-behandelaars']);
		$this->assertSame(self::CRUD, $this->verbs($vergunningen));

		// The same block gives a user outside the group nothing.
		$this->signIn('kcc-1', ['kcc-team']);
		$this->assertSame([], $this->verbs($vergunningen));
	}

	/**
	 * A user outside the only group a zaaktype names is refused on every verb, with the same message.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-deny-access-to-unauthorized-users-for-a-zaaktype
	 */
	public function testAUserOutsideTheGroupIsRefusedOnEveryVerbWithTheSameMessage(): void {
		$bezwaarschriften = $this->zaaktype('Bezwaarschriften', array_fill_keys(self::CRUD, ['juridisch-team']));
		$this->signIn('medewerker-1', ['medewerkers']);

		$this->assertSame([], $this->verbs($bezwaarschriften));
		foreach (self::CRUD as $verb) {
			try {
				$this->handler->checkPermission($bezwaarschriften, $verb, new PermissionCheckOptions(userId: 'medewerker-1'));
				$this->fail('The ' . $verb . ' check let a user outside the group through.');
			} catch (NotAuthorizedException $refusal) {
				$this->assertStringContainsString('does not have permission', $refusal->getMessage(), $verb);
			}
		}
	}

	/**
	 * Create and update name different groups: the creator may create and not update.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-separate-read-and-write-permissions-per-zaaktype
	 */
	public function testACreatorWhoIsNoBehandelaarMayCreateButNotUpdate(): void {
		$meldingen = $this->zaaktype('Meldingen openbare ruimte', [
			'read' => ['kcc-team', 'behandelaars'],
			'create' => ['kcc-team'],
			'update' => ['behandelaars'],
			'delete' => ['admin'],
		]);

		$this->signIn('kcc-1', ['kcc-team']);
		$this->assertSame(['create', 'read'], $this->verbs($meldingen));

		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessageMatches("/does not have permission to 'update'/");
		$this->handler->checkPermission($meldingen, 'update', new PermissionCheckOptions(userId: 'kcc-1'));
	}

	/**
	 * Each of several groups listed for one verb is admitted on its own; another group is not.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-multiple-groups-authorized-for-the-same-zaaktype-action
	 */
	public function testEachListedGroupReadsAndAnUnlistedOneDoesNot(): void {
		$klachten = $this->zaaktype('Klachten', ['read' => ['kcc-team', 'juridisch-team', 'management']]);

		foreach (['kcc-team', 'juridisch-team', 'management'] as $group) {
			// The listed group sits last among the user's groups, so the first one does not decide.
			$this->signIn("lid-$group", ['vrienden-van-de-koffie', $group]);
			$this->assertTrue($this->may($klachten, 'read'), "A member of $group was refused");
		}

		$this->signIn('buitenstaander', ['vrienden-van-de-koffie']);
		$this->assertFalse($this->may($klachten, 'read'));
	}

	/**
	 * A user granted read on a group-restricted zaaktype reads it and may not write or delete.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-delegated-access-for-a-single-user
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-delegated-access-for-a-single-user-on-a-zaaktype
	 */
	public function testADelegatedReaderReadsAndMayNotWriteOrDelete(): void {
		$personeelszaken = $this->zaaktype('Personeelszaken', [
			'read' => ['hr-team', 'user:extern-adviseur'],
			'create' => ['hr-team'],
			'update' => ['hr-team'],
			'delete' => ['hr-team'],
		]);

		$this->signIn('extern-adviseur', ['externen']);
		$this->assertSame(['read'], $this->verbs($personeelszaken));

		// The grant names one user: a colleague in the same group gets nothing.
		$this->signIn('extern-collega', ['externen']);
		$this->assertSame([], $this->verbs($personeelszaken));
	}

	/**
	 * A group read and a delegated update combine; revoking the delegation leaves the group read.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-delegation-does-not-affect-group-permissions
	 */
	public function testRevokingADelegationLeavesTheGroupRead(): void {
		$this->signIn('jan', ['kcc-team']);

		$delegated = $this->zaaktype('Meldingen', ['read' => ['kcc-team'], 'update' => ['behandelaars', 'user:jan']]);
		$this->assertSame(['read', 'update'], $this->verbs($delegated));

		$revoked = $this->zaaktype('Meldingen', ['read' => ['kcc-team'], 'update' => ['behandelaars']]);
		$this->handler->clearPermissionCache();
		$this->assertSame(['read'], $this->verbs($revoked));
	}

	/**
	 * Role groups scoped to a zaaktype: a behandelaar of one and raadpleger of another.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-user-has-different-roles-for-different-zaaktypes
	 */
	public function testARoleGroupCountsOnlyForItsOwnZaaktype(): void {
		$vergunningen = $this->zaaktype('Vergunningen', [
			'read' => ['vergunningen-behandelaar', 'vergunningen-raadpleger'],
			'update' => ['vergunningen-behandelaar'],
		]);
		$klachten = $this->zaaktype('Klachten', [
			'read' => ['klachten-raadpleger', 'klachten-behandelaar'],
			'update' => ['klachten-behandelaar'],
		]);
		$this->signIn('behandelaar-1', ['vergunningen-behandelaar', 'klachten-raadpleger']);

		$this->assertTrue($this->may($klachten, 'read'));
		$this->assertFalse($this->may($klachten, 'update'));
		$this->assertTrue($this->may($vergunningen, 'update'));
	}

	/**
	 * One shared group named in several zaaktypes' read rules reads all of them, and only those.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-wildcard-domain-group-grants-access-to-all-zaaktypes-of-a-role-level
	 */
	public function testASharedGroupReadsEveryZaaktypeThatNamesIt(): void {
		$naming = [
			$this->zaaktype('Vergunningen', ['read' => ['vergunningen-raadpleger', 'elk-zaaktype-raadpleger']]),
			$this->zaaktype('Klachten', ['read' => ['klachten-raadpleger', 'elk-zaaktype-raadpleger']]),
			$this->zaaktype('Bezwaarschriften', ['read' => ['elk-zaaktype-raadpleger']]),
		];
		$notNaming = $this->zaaktype('Personeelszaken', ['read' => ['hr-team']]);
		$this->signIn('manager-1', ['elk-zaaktype-raadpleger']);

		foreach ($naming as $schema) {
			$this->assertTrue($this->may($schema, 'read'), $schema->getTitle() . ' was refused');
			$this->assertFalse($this->may($schema, 'update'), $schema->getTitle() . ' let a raadpleger update');
		}

		$this->assertFalse($this->may($notNaming, 'read'));
	}

	/**
	 * A user in several role groups of one zaaktype holds the union of their verbs.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-role-hierarchy-through-group-composition
	 */
	public function testCumulativeRoleGroupsGiveTheUnionOfTheirVerbs(): void {
		$vergunningen = $this->zaaktype('Vergunningen', [
			'read' => ['vergunningen-raadpleger'],
			'create' => ['vergunningen-behandelaar'],
			'update' => ['vergunningen-behandelaar', 'vergunningen-coordinator'],
			'delete' => ['vergunningen-beheerder'],
		]);

		$this->signIn('raadpleger-1', ['vergunningen-raadpleger']);
		$this->assertSame(['read'], $this->verbs($vergunningen));

		$this->signIn('coordinator-1', ['vergunningen-coordinator', 'vergunningen-behandelaar', 'vergunningen-raadpleger']);
		$this->assertSame(['create', 'read', 'update'], $this->verbs($vergunningen));
	}

	/**
	 * Two groups whose read rules match different confidentiality levels see different objects.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-higher-clearance-group-sees-more-confidential-objects
	 */
	public function testAHigherClearanceGroupReadsMoreConfidentialObjects(): void {
		$upToConfidentieel = ['openbaar', 'beperkt_openbaar', 'intern', 'zaakvertrouwelijk', 'vertrouwelijk', 'confidentieel'];
		$upToIntern = ['openbaar', 'beperkt_openbaar', 'intern'];
		$zaken = $this->zaaktype('Zaken', [
			'read' => [
				['group' => 'management', 'match' => ['vertrouwelijkheidaanduiding' => ['$in' => $upToConfidentieel]]],
				['group' => 'kcc-team', 'match' => ['vertrouwelijkheidaanduiding' => ['$in' => $upToIntern]]],
			],
		]);
		$levels = [...$upToConfidentieel, 'geheim'];

		$this->signIn('manager-1', ['management']);
		$this->assertSame($upToConfidentieel, $this->readableLevels($zaken, $levels));

		$this->signIn('kcc-1', ['kcc-team']);
		$this->assertSame($upToIntern, $this->readableLevels($zaken, $levels));
	}

	/**
	 * The levels of the objects, one per level, the signed-in user may read.
	 *
	 * @param Schema       $schema The zaaktype.
	 * @param list<string> $levels One object is made at each of these levels.
	 *
	 * @return list<string>
	 */
	private function readableLevels(Schema $schema, array $levels): array {
		$readable = [];
		foreach ($levels as $n => $level) {
			$object = new ObjectEntity();
			$object->setUuid("zaak-$n");
			$object->setObject(['vertrouwelijkheidaanduiding' => $level]);
			$ask = (new PermissionAsk(schema: $schema, action: 'read'))
				->askedBy(userId: $this->uid, objectOwner: null)
				->about(object: $object, register: null);
			if ($this->handler->hasPermission(ask: $ask) === true) {
				$readable[] = $level;
			}
		}

		return $readable;
	}

	/**
	 * A register's default block answers for a schema without one of its own.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-schema-inherits-default-authorization-from-register
	 */
	public function testASchemaWithoutABlockReadsTheRegisterDefault(): void {
		$this->inRegister(['read' => ['alle-medewerkers'], 'create' => ['behandelaars']]);
		$standaardZaak = $this->zaaktype('Standaard zaak', []);

		$this->signIn('medewerker-1', ['alle-medewerkers']);
		$this->assertSame(['read'], $this->verbs($standaardZaak));

		$this->signIn('behandelaar-1', ['behandelaars']);
		$this->assertSame(['create'], $this->verbs($standaardZaak));

		$this->signIn('buitenstaander', ['vrienden-van-de-koffie']);
		$this->assertSame([], $this->verbs($standaardZaak));
	}

	/**
	 * A schema's own block wins over the register default: a register reader is refused with a 403.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-schema-level-authorization-overrides-register-defaults
	 */
	public function testASchemaBlockOverridesTheRegisterDefault(): void {
		$this->inRegister(['read' => ['alle-medewerkers']]);
		$vertrouwelijk = $this->zaaktype('Vertrouwelijk zaaktype', ['read' => ['directie']]);

		$this->signIn('directeur-1', ['alle-medewerkers', 'directie']);
		$this->assertTrue($this->may($vertrouwelijk, 'read'));

		$this->signIn('medewerker-1', ['alle-medewerkers']);
		$this->assertFalse($this->may($vertrouwelijk, 'read'));
		$this->expectException(NotAuthorizedException::class);
		$this->handler->checkPermission($vertrouwelijk, 'read', new PermissionCheckOptions(userId: 'medewerker-1'));
	}

	/**
	 * Put every schema in a register `zaakregistratie` with this default block.
	 *
	 * @param array<string, mixed> $authorization The register's block.
	 */
	private function inRegister(array $authorization): void {
		$register = new Register();
		$register->setId(10);
		$register->setTitle('Zaakregistratie');
		$register->setAuthorization($authorization);
		$register->setConfiguration([]);
		$this->register = $register;
	}
}

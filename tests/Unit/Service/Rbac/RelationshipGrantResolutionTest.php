<?php

/**
 * A grant from a party relationship, resolved through the one evaluator (REQ-GSR-002).
 *
 * A relationship schema declares the verbs each relationship type grants on
 * the other party's records. Every case goes through
 * `PermissionHandler::hasPermission()` (and `provenanceFor()` for the scopes
 * read) with a real `PartyRelationshipGrantResolver` over a link table, a set
 * of relationship records and a clock the case controls.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use DateTime;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\PartyRelationshipRecordsInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\ContactLinkRoleOccupants;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\SearchedPartyRelationshipRecords;
use OCA\OpenRegister\Service\Object\ProvenanceRequest;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementMode;
use OCA\OpenRegister\Service\Rbac\DenyEntryMatcher;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCA\OpenRegister\Service\Rbac\PartyRelationshipGrantResolver;
use OCA\OpenRegister\Service\Rbac\PartyRelationshipSources;
use OCA\OpenRegister\Service\Rbac\PartyRoleSlotResolver;
use OCA\OpenRegister\Service\Rbac\ProvenanceResolver;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory;
use OCP\AppFramework\Utility\ITimeFactory;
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
use RuntimeException;

/**
 * The relationship grant end to end through the permission handler, with a clock fixture.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\PartyRelationshipGrantResolver::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\PartyRelationship::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PartyRelationshipSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RelationshipGrantAsk::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\RelationshipGrantDeclaration::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ProvenanceResolver::class)]
#[CoversClass(\OCA\OpenRegister\Service\SearchedPartyRelationshipRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\AuthorizationBlock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\ContactLinkRoleOccupants::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DenialQuestion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ProvenanceRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyQuestion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantConstraints::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PartyRoleSlotResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ProvenanceOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RoleActionMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UndecidablePosture::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\ContactLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PartyRoleSlots::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RelationshipTerms::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\DeclarationNames::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ProvenanceDenials::class)]
class RelationshipGrantResolutionTest extends TestCase {

	/**
	 * The fixed day every case evaluates on.
	 *
	 * @var string
	 */
	private const TODAY = '2026-06-15 10:00:00';

	/**
	 * The party the record is filed against (the represented person).
	 *
	 * @var string
	 */
	private const PERSON = 'a0000000-0000-4000-8000-000000000001';

	/**
	 * The party at the granting end (the gemachtigde).
	 *
	 * @var string
	 */
	private const AGENT = 'a0000000-0000-4000-8000-000000000002';

	/**
	 * The link rows per object uuid.
	 *
	 * @var array<string, array<int, ContactLink>>
	 */
	private array $links = [];

	/**
	 * The relationship records, by uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $relationships = [];

	/**
	 * When set, the relationship lookup throws this.
	 *
	 * @var RuntimeException|null
	 */
	private ?RuntimeException $lookupFailure = null;

	/**
	 * Distinct schema ids, so the verdict memo never answers for another case.
	 *
	 * @var integer
	 */
	private int $schemaCounter = 900;

	/**
	 * Distinct object uuids.
	 *
	 * @var integer
	 */
	private int $objectCounter = 0;

	/**
	 * Reset the fixtures before every case.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->links = [];
		$this->relationships = [];
		$this->lookupFailure = null;
	}//end setUp()

	/**
	 * The relationship schema's declaration.
	 *
	 * @param array<string, mixed> $overrides Keys replacing the default declaration's.
	 *
	 * @return Schema The relationship schema.
	 */
	private static function relationshipSchema(array $overrides = []): Schema {
		$schema = new Schema();
		$schema->setId(42);
		$schema->setTitle('Relationship');
		$schema->setConfiguration(
			[
				'x-openregister-relationship-grants' => array_merge(
					['types' => ['gemachtigde' => ['read']], 'actsAs' => ['self']],
					$overrides
				),
			]
		);

		return $schema;
	}//end relationshipSchema()

	/**
	 * The resolver under test, over the fake tables and the fixed clock.
	 *
	 * @param Schema $relationshipSchema The schema declaring the grants.
	 *
	 * @return PartyRelationshipGrantResolver The resolver.
	 */
	private function resolver(Schema $relationshipSchema): PartyRelationshipGrantResolver {
		$links = $this->createMock(ContactLinkMapperInterface::class);
		$links->method('findByObjectUuid')->willReturnCallback(fn (string $uuid): array => ($this->links[$uuid] ?? []));
		$links->method('findPartiesForObject')->willReturnCallback(
			fn (string $uuid): array => array_values(array_filter(($this->links[$uuid] ?? []), static fn (ContactLink $link): bool => $link->isPartyLink()))
		);
		$links->expects($this->never())->method('insert');
		$links->expects($this->never())->method('update');

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAllWithConfigurationKey')->willReturn([$relationshipSchema]);

		$linkRegistry = $this->createMock(RegisterMapperInterface::class);
		$linkRegistry->method('getAllRegisterIdsWithSchema')->willReturn([]);
		$parties = new SearchedPartyRelationshipRecords(container: $this->createMock(ContainerInterface::class), registers: $linkRegistry, links: $links);

		$records = $this->createMock(PartyRelationshipRecordsInterface::class);
		$records->method('partiesOfRecord')->willReturnCallback(
			static fn (string $uuid, array $roles, DateTime $today): array => $parties->partiesOfRecord(objectUuid: $uuid, roles: $roles, today: $today)
		);
		$records->method('recordsNaming')->willReturnCallback(
			function (int $schemaId, string $property, string $partyUuid): array {
				if ($this->lookupFailure !== null) {
					throw $this->lookupFailure;
				}

				return array_filter($this->relationships, static fn (array $data): bool => ($data[$property] ?? null) === $partyUuid);
			}
		);

		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('getDateTime')->willReturnCallback(static fn (): DateTime => new DateTime(self::TODAY));

		$occupants = new PartyRoleSlotResolver(links: new ContactLinkRoleOccupants(links: $links), logger: new NullLogger());

		return new PartyRelationshipGrantResolver(
			sources: new PartyRelationshipSources(schemas: $schemas, relationships: $records, roles: $occupants),
			clock: $clock,
			logger: new NullLogger()
		);
	}//end resolver()

	/**
	 * A handler answering for one caller, with the relationship resolver.
	 *
	 * @param string      $userId             The caller.
	 * @param string[]    $groups             The caller's groups.
	 * @param Schema|null $relationshipSchema The declaring schema; the default one when null.
	 *
	 * @return \OCA\OpenRegister\Service\Object\PermissionHandler The handler, deny enforcing.
	 */
	private function handlerFor(string $userId, array $groups = [], ?Schema $relationshipSchema = null) {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($userId);
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturn($user);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturn(false);
		$appConfig->method('getValueString')->willReturn(DenyEnforcementMode::MODE_ENFORCING);
		$logger = new NullLogger();

		return PermissionHandlerFactory::create(
			userSession: $userSession,
			userManager: $userManager,
			groupManager: $groupManager,
			schemaMapper: $this->createMock(SchemaMapper::class),
			objectEntityMapper: $this->createMock(MagicMapper::class),
			conditionMatcher: $this->createMock(ConditionMatcher::class),
			appConfig: $appConfig,
			logger: $logger,
			container: $this->container(),
			objectScopeResolver: new ObjectScopeResolver(),
			denyResolver: new DenyResolver(new DenyEntryMatcher()),
			denyEnforcementMode: new DenyEnforcementMode($appConfig, $logger),
			relationshipGrants: $this->resolver(relationshipSchema: ($relationshipSchema ?? self::relationshipSchema()))
		);
	}//end handlerFor()

	/**
	 * A container that knows a register and nothing else.
	 *
	 * @return ContainerInterface The container.
	 */
	private function container(): ContainerInterface {
		$register = new Register();
		$register->setId(9);
		$register->setTitle('Zaken');
		$register->setSlug('zaken');

		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('getFirstRegisterWithSchema')->willReturn(9);
		$registerMapper->method('find')->willReturn($register);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($registerMapper): mixed {
				if ($id === RegisterMapperInterface::class) {
					return $registerMapper;
				}

				throw new RuntimeException(sprintf('nothing registered for %s', $id));
			}
		);

		return $container;
	}//end container()

	/**
	 * A schema whose rules let staff read, and optionally deny a group.
	 *
	 * @param array $authorization The schema block.
	 *
	 * @return Schema The schema.
	 */
	private function schema(array $authorization = ['read' => ['medewerkers']]): Schema {
		$this->schemaCounter++;
		$schema = new Schema();
		$schema->setId($this->schemaCounter);
		$schema->setTitle('Zaak');
		$schema->setAuthorization($authorization);

		return $schema;
	}//end schema()

	/**
	 * A record filed against a party, in a role, owned by somebody who is never the caller.
	 *
	 * @param string $party   The party.
	 * @param string $role    The party's role on the record.
	 * @param bool   $primary Whether the record is filed against that party.
	 *
	 * @return ObjectEntity The record.
	 */
	private function recordOf(string $party = self::PERSON, string $role = 'aanvrager', bool $primary = true): ObjectEntity {
		$this->objectCounter++;
		$object = new ObjectEntity();
		$object->setUuid(sprintf('5207a000-0000-4000-8000-%012d', $this->objectCounter));
		$object->setObject(['title' => 'een aanvraag']);
		$object->setOwner('eigenaar');

		$link = new ContactLink();
		$link->setObjectUuid((string)$object->getUuid());
		$link->setContactUid(ContactLink::partyUid($party));
		$link->setPartyUuid($party);
		$link->setRole($role);
		$link->setPrimaryParty($primary);
		$this->links[(string)$object->getUuid()][] = $link;

		return $object;
	}//end recordOf()

	/**
	 * Let a user act for a party: a user link on the party's own record.
	 *
	 * @param string $userId The user.
	 * @param string $party  The party.
	 * @param string $role   The role on the party's record.
	 *
	 * @return void
	 */
	private function actsFor(string $userId, string $party = self::AGENT, string $role = 'self'): void {
		$link = new ContactLink();
		$link->setObjectUuid($party);
		$link->setContactUid(ContactLink::USER_UID_PREFIX . $userId);
		$link->setUserId($userId);
		$link->setRole($role);
		$this->links[$party][] = $link;
	}//end actsFor()

	/**
	 * Record a relationship from the agent to the person.
	 *
	 * @param string      $type  The relationship type.
	 * @param string|null $start The first day.
	 * @param string|null $end   The last day.
	 *
	 * @return string The relationship's uuid.
	 */
	private function relate(string $type = 'gemachtigde', ?string $start = '2026-01-01', ?string $end = null): string {
		$uuid = sprintf('r%07d-0000-4000-8000-000000000000', count($this->relationships));
		$this->relationships[$uuid] = [
			'fromContact' => self::AGENT,
			'toContact' => self::PERSON,
			'type' => $type,
			'startDate' => $start,
			'endDate' => $end,
		];

		return $uuid;
	}//end relate()

	/**
	 * Whether a user may do one action on one record.
	 *
	 * @param string       $userId The caller.
	 * @param ObjectEntity $object The record.
	 * @param string       $action The action.
	 * @param array        $rules  The schema block.
	 * @param string[]     $groups The caller's groups.
	 *
	 * @return bool The verdict.
	 */
	private function may(string $userId, ObjectEntity $object, string $action = 'read', array $rules = ['read' => ['medewerkers']], array $groups = []): bool {
		return $this->handlerFor(userId: $userId, groups: $groups)->hasPermission(
			ask: (new PermissionAsk(schema: $this->schema(authorization: $rules), action: $action))
				->askedBy(userId: $userId, objectOwner: $object->getOwner())
				->about(object: $object, register: null)
		);
	}//end may()

	/**
	 * A gemachtigde reads what they are entitled to read; somebody else does not.
	 *
	 * @return void
	 */
	public function testACurrentRelationshipGrantsTheDeclaredVerb(): void {
		$record = $this->recordOf();
		$this->actsFor(userId: 'gemachtigde');
		$this->relate();

		$this->assertTrue($this->may(userId: 'gemachtigde', object: $record));
		$this->assertFalse($this->may(userId: 'buurman', object: $record));
	}//end testACurrentRelationshipGrantsTheDeclaredVerb()

	/**
	 * The relationship carries only the verbs its type declares.
	 *
	 * @return void
	 */
	public function testTheRelationshipCarriesOnlyItsDeclaredVerbs(): void {
		$record = $this->recordOf();
		$this->actsFor(userId: 'gemachtigde');
		$this->relate();

		$this->assertFalse($this->may(userId: 'gemachtigde', object: $record, action: 'update'));
		$this->assertFalse($this->may(userId: 'gemachtigde', object: $record, action: 'delete'));
	}//end testTheRelationshipCarriesOnlyItsDeclaredVerbs()

	/**
	 * A relationship of an undeclared type grants nothing.
	 *
	 * @return void
	 */
	public function testAnUndeclaredTypeGrantsNothing(): void {
		$record = $this->recordOf();
		$this->actsFor(userId: 'gemachtigde');
		$this->relate(type: 'buurman');

		$this->assertFalse($this->may(userId: 'gemachtigde', object: $record));
	}//end testAnUndeclaredTypeGrantsNothing()

	/**
	 * The access ends with the mandate: an ended relationship grants nothing.
	 *
	 * The period's last day still counts; the day after it does not.
	 *
	 * @return void
	 */
	public function testAnEndedRelationshipGrantsNothing(): void {
		$record = $this->recordOf();
		$this->actsFor(userId: 'gemachtigde');
		$this->relate(start: '2026-01-01', end: '2026-06-14');
		$this->assertFalse($this->may(userId: 'gemachtigde', object: $record));

		$this->relationships = [];
		$this->relate(start: '2026-01-01', end: '2026-06-15');
		$this->assertTrue($this->may(userId: 'gemachtigde', object: $record), 'the last day of the period is still inside it');
	}//end testAnEndedRelationshipGrantsNothing()

	/**
	 * A future-dated relationship grants nothing until its first day.
	 *
	 * @return void
	 */
	public function testAFutureDatedRelationshipGrantsNothing(): void {
		$record = $this->recordOf();
		$this->actsFor(userId: 'gemachtigde');
		$this->relate(start: '2026-06-16');
		$this->assertFalse($this->may(userId: 'gemachtigde', object: $record));

		$this->relationships = [];
		$this->relate(start: '2026-06-15');
		$this->assertTrue($this->may(userId: 'gemachtigde', object: $record), 'the first day of the period is inside it');
	}//end testAFutureDatedRelationshipGrantsNothing()

	/**
	 * A period that cannot be read is not read as an open one.
	 *
	 * @return void
	 */
	public function testAnUnreadablePeriodGrantsNothing(): void {
		$record = $this->recordOf();
		$this->actsFor(userId: 'gemachtigde');
		$this->relate(start: '2026-01-01', end: 'niet een datum');

		$this->assertFalse($this->may(userId: 'gemachtigde', object: $record));
	}//end testAnUnreadablePeriodGrantsNothing()

	/**
	 * Only a user who acts for the party at the granting end holds the grant.
	 *
	 * @return void
	 */
	public function testOnlyAUserActingForTheGrantingPartyHoldsIt(): void {
		$record = $this->recordOf();
		$this->actsFor(userId: 'collega', role: 'medewerker');
		$this->relate();

		$this->assertFalse($this->may(userId: 'collega', object: $record), 'a role not named in actsAs is not acting for the party');

		$this->actsFor(userId: 'aanvrager-zelf', party: self::PERSON);
		$this->assertFalse($this->may(userId: 'aanvrager-zelf', object: $record), 'the wrong end of the relationship holds nothing through it');
	}//end testOnlyAUserActingForTheGrantingPartyHoldsIt()

	/**
	 * Without recordRoles only the primary party's records are reached; recordRoles widen that.
	 *
	 * @return void
	 */
	public function testWhichRecordsAreThePartysFollowsTheDeclaration(): void {
		$record = $this->recordOf(role: 'betrokkene', primary: false);
		$this->actsFor(userId: 'gemachtigde');
		$this->relate();

		$this->assertFalse($this->may(userId: 'gemachtigde', object: $record));

		$widened = self::relationshipSchema(['recordRoles' => ['betrokkene']]);
		$this->assertTrue(
			$this->handlerFor(userId: 'gemachtigde', relationshipSchema: $widened)->hasPermission(
				ask: (new PermissionAsk(schema: $this->schema(), action: 'read'))
					->askedBy(userId: 'gemachtigde', objectOwner: 'eigenaar')
					->about(object: $record, register: null)
			)
		);
	}//end testWhichRecordsAreThePartysFollowsTheDeclaration()

	/**
	 * A deny still beats a relationship grant.
	 *
	 * @return void
	 */
	public function testADenyBeatsTheRelationship(): void {
		$record = $this->recordOf();
		$this->actsFor(userId: 'gemachtigde');
		$this->relate();

		$rules = ['read' => ['medewerkers'], 'deny' => ['read' => ['geblokkeerd']]];
		$this->assertFalse($this->may(userId: 'gemachtigde', object: $record, rules: $rules, groups: ['geblokkeerd']));
	}//end testADenyBeatsTheRelationship()

	/**
	 * A lookup that fails grants nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableRelationshipGrantsNothing(): void {
		$record = $this->recordOf();
		$this->actsFor(userId: 'gemachtigde');
		$this->relate();
		$this->lookupFailure = new RuntimeException('search down');

		$this->assertFalse($this->may(userId: 'gemachtigde', object: $record));
	}//end testAnUnreadableRelationshipGrantsNothing()

	/**
	 * Nothing is written onto the records: the grant is read, never copied.
	 *
	 * @return void
	 */
	public function testNothingIsWrittenOntoTheRecords(): void {
		$records = [$this->recordOf(), $this->recordOf(), $this->recordOf()];
		$this->actsFor(userId: 'gemachtigde');
		$this->relate();

		foreach ($records as $record) {
			$before = [$record->getAuthorization(), $record->getObject()];
			$this->assertTrue($this->may(userId: 'gemachtigde', object: $record));
			$this->assertSame($before, [$record->getAuthorization(), $record->getObject()], 'a grant was written onto the record');
		}
	}//end testNothingIsWrittenOntoTheRecords()

	/**
	 * The scopes read names the relationship as the source.
	 *
	 * @return void
	 */
	public function testTheScopesReadNamesTheRelationship(): void {
		$record = $this->recordOf();
		$this->actsFor(userId: 'gemachtigde');
		$uuid = $this->relate(end: '2026-12-31');

		$provenance = $this->handlerFor(userId: 'gemachtigde')->provenanceFor(
			request: new ProvenanceRequest(schema: $this->schema(), actions: ['read', 'update'], userId: 'gemachtigde', object: $record)
		);

		$this->assertTrue($provenance['read']['granted']);
		$this->assertSame(ProvenanceResolver::SOURCE_RELATIONSHIP, $provenance['read']['source']);
		$this->assertSame($uuid, $provenance['read']['relationship']['uuid']);
		$this->assertSame('gemachtigde', $provenance['read']['relationship']['type']);
		$this->assertSame(self::AGENT, $provenance['read']['relationship']['from']);
		$this->assertSame('2026-12-31', $provenance['read']['relationship']['validUntil']);
		$this->assertFalse($provenance['update']['granted']);
		$this->assertNotSame(ProvenanceResolver::SOURCE_RELATIONSHIP, $provenance['update']['source']);
	}//end testTheScopesReadNamesTheRelationship()

	/**
	 * A rule that already grants the verb stays the named source.
	 *
	 * @return void
	 */
	public function testARuleGrantIsNamedBeforeTheRelationship(): void {
		$record = $this->recordOf();
		$this->actsFor(userId: 'gemachtigde');
		$this->relate();

		$provenance = $this->handlerFor(userId: 'gemachtigde', groups: ['medewerkers'])->provenanceFor(
			request: new ProvenanceRequest(schema: $this->schema(), actions: ['read'], userId: 'gemachtigde', object: $record)
		);

		$this->assertTrue($provenance['read']['granted']);
		$this->assertNotSame(ProvenanceResolver::SOURCE_RELATIONSHIP, $provenance['read']['source']);
	}//end testARuleGrantIsNamedBeforeTheRelationship()
}//end class

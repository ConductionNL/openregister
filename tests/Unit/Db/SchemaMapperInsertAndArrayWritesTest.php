<?php

/**
 * SchemaMapper's insert path: the scoped-property guard refuses before anything is written, and the array writes.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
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

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The real SchemaMapper with a recording database.
 *
 * @covers \OCA\OpenRegister\Db\SchemaMapper
 * @uses   \OCA\OpenRegister\Service\Schemas\ScopedField
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Db\RequestIdentityMap
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\AccessDeclarationChecks
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationChecks
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\AuthorizationBlockCheck
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\ConfigurationFields
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\FacetConfiguration
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\IdentityDeclarationCheck
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\PropertyDeclarationRefusals
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\ReferenceNormaliser
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\RelationDeclarationCheck
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\SchemaComposition
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\SchemaDefaults
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\SchemaRequestMemo
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\SubjectDeclarationRefusals
 * @uses   \OCA\OpenRegister\Db\Schema\ConfigurationEntryRules
 * @uses   \OCA\OpenRegister\Db\Schema\ConfigurationValidator
 * @uses   \OCA\OpenRegister\Db\Schema\ConfigurationValueRules
 * @uses   \OCA\OpenRegister\Db\Schema\InversedByNormaliser
 * @uses   \OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold
 * @uses   \OCA\OpenRegister\Db\Tenancy\EntityRbacTrait
 * @uses   \OCA\OpenRegister\Db\Tenancy\OrganisationWriteGuardTrait
 * @uses   \OCA\OpenRegister\Db\Tenancy\TenancyIdentityTrait
 * @uses   \OCA\OpenRegister\Db\Tenancy\TenancyServices
 * @uses   \OCA\OpenRegister\Event\AbstractSchemaEvent
 * @uses   \OCA\OpenRegister\Kernel\Contracts\AdministratorCheck
 * @uses   \OCA\OpenRegister\Service\Rbac\AuthorizationEdit
 * @uses   \OCA\OpenRegister\Service\Rbac\MetadataConditionFindings
 * @uses   \OCA\OpenRegister\Service\Rbac\RbacChecks
 * @uses   \OCA\OpenRegister\Service\Rbac\RecordMetadataConditions
 * @uses   \OCA\OpenRegister\Service\Rbac\RuleColumns
 * @uses   \OCA\OpenRegister\Service\Rbac\SchemaSave
 * @uses   \OCA\OpenRegister\Service\Rbac\StoredRuleBlocks
 * @uses   \OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings
 * @uses   \OCA\OpenRegister\Service\Relation\DeclaredProperty
 * @uses   \OCA\OpenRegister\Service\Relation\RelationAnnotationValidator
 * @uses   \OCA\OpenRegister\Service\Relation\RelationTypeResolver
 * @uses   \OCA\OpenRegister\Service\Schemas\CodedChoiceDeclaration
 * @uses   \OCA\OpenRegister\Service\Schemas\ErrorMessagesDeclaration
 * @uses   \OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration
 * @uses   \OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclaration
 * @uses   \OCA\OpenRegister\Service\Schemas\GeneratedIdentifierChecks
 * @uses   \OCA\OpenRegister\Service\Schemas\ReservedIdentifiers
 * @uses   \OCA\OpenRegister\Service\Schemas\PropertySourceDeclaration
 * @uses   \OCA\OpenRegister\Service\Schemas\PropertyTitles
 * @uses   \OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler
 * @uses   \OCA\OpenRegister\Service\Schemas\PropertyVocabularyException
 * @uses   \OCA\OpenRegister\Service\Schemas\ReferenceFilterDeclaration
 * @uses   \OCA\OpenRegister\Service\Schemas\RepeatingGroupDeclarationRun
 * @uses   \OCA\OpenRegister\Service\Schemas\RepeatingGroupDeclarationValidator
 * @uses   \OCA\OpenRegister\Service\Schemas\RequiredWhenDeclaration
 * @uses   \OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators
 * @uses   \OCA\OpenRegister\Service\Schemas\ScopedPropertyDeclaration
 * @uses   \OCA\OpenRegister\Service\Schemas\ScopedPropertyGovernance
 * @uses   \OCA\OpenRegister\Service\Schemas\SemanticReferenceDeclaration
 * @uses   \OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator
 * @uses   \OCA\OpenRegister\Service\Schemas\UniqueConstraintDeclarations
 * @uses   \OCA\OpenRegister\Service\Search\SearchResultDeclaration
 * @uses   \OCA\OpenRegister\Service\Vocabulary\CodedPropertyDeclarationFactory
 * @uses \OCA\OpenRegister\Db\EntityChangeDetector
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaReadTrace
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationCheck
 * @uses \OCA\OpenRegister\Db\Schema\PropertySourceConfigShape
 * @uses \OCA\OpenRegister\Event\SchemaUpdatedEvent
 * @uses \OCA\OpenRegister\Service\Relation\RelationPropertyShape
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses   \OCA\OpenRegister\Service\Schemas\RequiredWhenComparison
 */
final class SchemaMapperInsertAndArrayWritesTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * Events the mapper dispatched.
	 *
	 * @var array<int, object>
	 */
	private array $dispatched = [];

	/**
	 * The schema find() answers with, when a test stands it in.
	 *
	 * @var Schema|null
	 */
	private ?Schema $stored = null;

	/**
	 * A mapper whose caller is the given user in the given groups.
	 *
	 * @param string        $userId The caller.
	 * @param array<string> $groups Their groups.
	 *
	 * @return SchemaMapper The mapper.
	 */
	private function mapperFor(string $userId, array $groups): SchemaMapper {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($userId);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);
		$groupManager->method('isAdmin')->willReturn(in_array('admin', $groups, true));

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturn(25);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (object $event): void {
				$this->dispatched[] = $event;
			}
		);

		$tenancy = new TenancyServices(organisationMapper: $this->createMock(OrganisationMapper::class), userSession: $session, groupManager: $groupManager);
		$services = new SchemaMapperServices(eventDispatcher: $dispatcher, validator: new PropertyValidatorHandler(), logger: new NullLogger());
		if ($this->stored !== null) {
			// find() reads through the row cache and the read trace; hand back the stored schema instead.
			$mapper = new class(db: $db, tenancy: $tenancy, appConfig: $appConfig, services: $services) extends SchemaMapper {
				public ?Schema $found = null;

				public function find(string|int $id, array|null $_extend = [], bool $_rbac = true, bool $_multitenancy = true): Schema {
					return $this->found;
				}
			};
			$mapper->found = $this->stored;

			return $mapper;
		}

		return new SchemaMapper(
			db: $db,
			tenancy: new TenancyServices(organisationMapper: $this->createMock(OrganisationMapper::class), userSession: $session, groupManager: $groupManager),
			appConfig: $appConfig,
			services: new SchemaMapperServices(eventDispatcher: $dispatcher, validator: new PropertyValidatorHandler(), logger: new NullLogger())
		);
	}//end mapperFor()

	/**
	 * A schema with a property scoped to `team-a`.
	 *
	 * @return Schema The schema.
	 */
	private static function scoped(): Schema {
		$schema = new Schema();
		$schema->setTitle('Medewerker');
		$schema->setSlug('medewerker');
		$schema->setUuid('0d6f3c7a-1b2c-4d3e-8f4a-5b6c7d8e9f01');
		$schema->setProperties(['naam' => ['type' => 'string'], 'salaris' => ['type' => 'number', 'scope' => 'team-a']]);

		return $schema;
	}//end scoped()

	/**
	 * The statements the recorded builders executed.
	 *
	 * @return array<int, string>
	 */
	private function statements(): array {
		return array_values(array_filter($this->queryLog, static fn (string $line): bool => str_contains($line, 'executeStatement()')));
	}//end statements()

	/**
	 * The creation events the mapper dispatched.
	 *
	 * @return array<int, SchemaCreatedEvent>
	 */
	private function created(): array {
		return array_values(array_filter($this->dispatched, static fn (object $event): bool => $event instanceof SchemaCreatedEvent));
	}//end created()

	/**
	 * A caller outside the scope (administrators are exempt by design) is refused on insert before anything is written or announced.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function testInsertingAScopeYouAreNotInWritesNothing(): void {
		$this->queryLog = [];
		try {
			$this->mapperFor('bob', ['team-b'])->insert(self::scoped());
			$this->fail('a scope the caller is not in was inserted');
		} catch (ScopedPropertyException $e) {
			$this->assertStringContainsString('team-a', $e->getMessage());
		}

		$this->assertSame([], $this->statements());
		$this->assertSame([], $this->created());
	}//end testInsertingAScopeYouAreNotInWritesNothing()

	/**
	 * A member of the scope inserts the schema, and it is announced.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function testAMemberOfTheScopeInsertsIt(): void {
		$this->queryLog = [];
		$this->mapperFor('alice', ['team-a'])->insert(self::scoped());

		$this->assertCount(1, $this->statements());
		$this->assertStringContainsString("insert(openregister_schemas)", implode("\n", $this->queryLog));
		$this->assertCount(1, $this->created());
	}//end testAMemberOfTheScopeInsertsIt()

	/**
	 * A schema created from an array stores an empty required list, a uuid and a slug from its title.
	 *
	 * @return void
	 */
	public function testCreateFromArrayFillsRequiredAndIdentity(): void {
		$this->queryLog = [];
		$created = $this->mapperFor('admin', ['admin'])->createFromArray(['title' => 'Melding openbare ruimte', 'properties' => ['omschrijving' => ['type' => 'string']]]);

		$this->assertSame([], $created->getRequired());
		$this->assertNotEmpty(preg_grep('/setValue\(required, :p\d+\)/', $this->queryLog), 'the empty list is written');
		$this->assertNotEmpty($created->getUuid());
		$this->assertSame('melding-openbare-ruimte', $created->getSlug());
		$this->assertCount(1, $this->created());
	}//end testCreateFromArrayFillsRequiredAndIdentity()
	/**
	 * A stored schema at a version, as find() and the stored-row read see it.
	 *
	 * @param string|null $version The stored version.
	 *
	 * @return Schema The schema.
	 */
	private function storeAt(?string $version): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setTitle('Melding openbare ruimte');
		$schema->setSlug('melding-openbare-ruimte');
		$schema->setUuid('5b0f1e2d-3c4b-4a59-8e7f-6a5b4c3d2e10');
		$schema->setVersion($version);
		$schema->setProperties(['omschrijving' => ['type' => 'string']]);
		$schema->resetUpdatedFields();
		$this->stored = $schema;
		$this->queuedRows[] = [['id' => 7, 'uuid' => '5b0f1e2d-3c4b-4a59-8e7f-6a5b4c3d2e10', 'title' => 'Melding openbare ruimte', 'slug' => 'melding-openbare-ruimte', 'version' => $version, 'properties' => '{"omschrijving":{"type":"string"}}']];

		return $schema;
	}//end storeAt()

	/**
	 * An update without a version raises the patch number of the stored one and writes it.
	 *
	 * @return void
	 */
	public function testUpdateFromArrayRaisesThePatchVersion(): void {
		$this->storeAt('1.4.9');
		$this->queryLog = [];
		$updated = $this->mapperFor('admin', ['admin'])->updateFromArray(7, ['title' => 'Melding buitenruimte']);

		$this->assertSame('1.4.10', $updated->getVersion());
		$this->assertSame('Melding buitenruimte', $updated->getTitle());
		$this->assertNotEmpty(preg_grep('/update\(openregister_schemas, /', $this->queryLog), 'the schema is written');
		$this->assertContains('#2 param :p2 = 1.4.10, 2', $this->queryLog, 'the raised version is what is written');
		$this->assertCount(1, $this->statements());
	}//end testUpdateFromArrayRaisesThePatchVersion()

	/**
	 * A schema stored without a version starts counting from 0.0.0.
	 *
	 * @return void
	 */
	public function testUpdateFromArrayStartsAVersionlessSchemaAtOnepatch(): void {
		$this->storeAt(null);
		$updated = $this->mapperFor('admin', ['admin'])->updateFromArray(7, ['title' => 'Melding buitenruimte']);

		$this->assertSame('0.0.1', $updated->getVersion());
	}//end testUpdateFromArrayStartsAVersionlessSchemaAtOnepatch()

	/**
	 * A version in the update is kept as given, not raised.
	 *
	 * @return void
	 */
	public function testUpdateFromArrayKeepsAGivenVersion(): void {
		$this->storeAt('1.4.9');
		$updated = $this->mapperFor('admin', ['admin'])->updateFromArray(7, ['version' => '2.0.0']);

		$this->assertSame('2.0.0', $updated->getVersion());
	}//end testUpdateFromArrayKeepsAGivenVersion()
}//end class

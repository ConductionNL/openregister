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
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The real SchemaMapper with a recording database.
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ScopedField::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\RequestIdentityMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AccessDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AuthorizationBlockCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ConfigurationFields::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\FacetConfiguration::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\IdentityDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ReferenceNormaliser::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\RelationDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaComposition::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRequestMemo::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SubjectDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\InversedByNormaliser::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\EntityRbacTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\OrganisationWriteGuardTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\TenancyIdentityTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractSchemaEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationEdit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\MetadataConditionFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\SchemaSave::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\StoredRuleBlocks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\DeclaredProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationTypeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\CodedChoiceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ErrorMessagesDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertySourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyTitles::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyVocabularyException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ReferenceFilterDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\RepeatingGroupDeclarationRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\RepeatingGroupDeclarationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\RequiredWhenDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ScopedPropertyDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ScopedPropertyGovernance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SemanticReferenceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchResultDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Vocabulary\CodedPropertyDeclarationFactory::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityChangeDetector::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaReadTrace::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\PropertySourceConfigShape::class)]
#[UsesClass(\OCA\OpenRegister\Event\SchemaUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationPropertyShape::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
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

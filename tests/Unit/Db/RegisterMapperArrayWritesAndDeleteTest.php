<?php

/**
 * RegisterMapper's array writes and its refusal to delete a register that still holds objects.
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

use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperServices;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Event\RegisterCreatedEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Exception\ValidationException;
use OCP\AppFramework\Db\Entity;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * The real RegisterMapper with only the database, the stored row and the access checks stood in for.
 */
#[CoversClass(\OCA\OpenRegister\Db\RegisterMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\RegisterDeleteGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityChangeDetector::class)]
#[UsesClass(\OCA\OpenRegister\Db\IdentifierArms::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterTrait::class)]
#[UsesClass(\OCA\OpenRegister\Event\RegisterUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\ExactKeyHydration::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\OrganisationWriteGuardTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\TenancyIdentityTrait::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractRegisterEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterMapperHelper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\RequestIdentityMap::class)]
#[UsesClass(\OCA\OpenRegister\Event\RegisterCreatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\RegisterDeletedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class RegisterMapperArrayWritesAndDeleteTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * Events the mapper dispatched.
	 *
	 * @var array<int, object>
	 */
	public array $dispatched = [];

	/**
	 * The register the stood-in database holds.
	 *
	 * @var Register|null
	 */
	public static ?Register $stored = null;

	/**
	 * The statistics scopes the delete asked about.
	 *
	 * @var array<int, StatisticsScope>
	 */
	private array $asked = [];

	/**
	 * A mapper whose object store counts the given number of objects in any register.
	 *
	 * @param int $objects The objects the register still holds.
	 *
	 * @return RegisterMapper The mapper.
	 */
	private function mapper(int $objects = 0): RegisterMapper {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

		$objectStore = $this->createMock(MagicMapperInterface::class);
		$objectStore->method('getStatistics')->willReturnCallback(
			function (StatisticsScope $scope) use ($objects): array {
				$this->asked[] = $scope;
				return ['total' => $objects];
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): ?object => ($id === MagicMapperInterface::class ? $objectStore : null)
		);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (object $event): void {
				$this->dispatched[] = $event;
			}
		);

		return new class (
			$db,
			new TenancyServices($this->createMock(OrganisationMapper::class), $this->createMock(IUserSession::class), $this->createMock(IGroupManager::class)),
			$this->createMock(IAppConfig::class),
			new RegisterMapperServices($this->createMock(SchemaMapper::class), $container, $dispatcher, new NullLogger())
		) extends RegisterMapper {
			/**
			 * The stored register, as findEntity() would map its row.
			 *
			 * @param IQueryBuilder $query Ignored.
			 *
			 * @return Entity The stored register.
			 */
			protected function findEntity(IQueryBuilder $query): Entity {
				return clone RegisterMapperArrayWritesAndDeleteTest::$stored;
			}//end findEntity()

			/**
			 * Access is not under test.
			 *
			 * @param string $action     Ignored.
			 * @param string $entityType Ignored.
			 *
			 * @return void
			 */
			protected function verifyRbacPermission(string $action, string $entityType): void {
			}//end verifyRbacPermission()

			/**
			 * Access is not under test.
			 *
			 * @param Entity $entity Ignored.
			 *
			 * @return void
			 */
			protected function verifyOrganisationAccess(Entity $entity): void {
			}//end verifyOrganisationAccess()
		};
	}//end mapper()

	/**
	 * Store a register with the given version.
	 *
	 * @param string|null $version The stored version.
	 *
	 * @return Register The stored register.
	 */
	private static function store(?string $version = '1.4.9'): Register {
		$register = new Register();
		$register->setId(20);
		$register->setUuid('56700377-32ae-4fb2-bd20-346c68a51364');
		$register->setSlug('zaken');
		$register->setTitle('Zaken');
		$register->setVersion($version);
		$register->resetUpdatedFields();
		self::$stored = $register;

		return $register;
	}//end store()

	/**
	 * The statements the recorded builders executed.
	 *
	 * @return array<int, string>
	 */
	private function statements(): array {
		return array_values(array_filter($this->queryLog, static fn (string $line): bool => str_contains($line, 'executeStatement()')));
	}//end statements()

	/**
	 * A register that still holds objects is not deleted: nothing is written and no event goes out.
	 *
	 * @return void
	 */
	public function testARegisterThatStillHoldsObjectsIsNotDeleted(): void {
		$register = self::store();
		$this->queryLog = [];

		try {
			$this->mapper(objects: 3)->delete($register);
			$this->fail('a register with objects was deleted');
		} catch (ValidationException $e) {
			$this->assertSame('Cannot delete register: objects are still attached.', $e->getMessage());
		}

		$this->assertSame([], $this->statements());
		$this->assertSame([], $this->dispatched);
		$this->assertCount(1, $this->asked);
		$this->assertSame(20, $this->asked[0]->registerId, 'the count is of this register');
	}//end testARegisterThatStillHoldsObjectsIsNotDeleted()

	/**
	 * An empty register is deleted and announced.
	 *
	 * @return void
	 */
	public function testAnEmptyRegisterIsDeletedAndAnnounced(): void {
		$register = self::store();
		$this->queryLog = [];

		$this->assertSame($register, $this->mapper(objects: 0)->delete($register));
		$this->assertCount(1, $this->statements());
		$this->assertStringContainsString('delete(', implode("\n", $this->queryLog));
		$this->assertCount(1, $this->dispatched);
		$this->assertInstanceOf(RegisterDeletedEvent::class, $this->dispatched[0]);
	}//end testAnEmptyRegisterIsDeletedAndAnnounced()

	/**
	 * A register created from an array gets a uuid, a slug from its title and a version, and is announced.
	 *
	 * @return void
	 */
	public function testCreateFromArrayFillsTheIdentityAndInserts(): void {
		$this->queryLog = [];
		$created = $this->mapper()->createFromArray(['title' => 'Vergunningen en meldingen']);

		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string) $created->getUuid());
		$this->assertSame('vergunningen-en-meldingen', $created->getSlug());
		$this->assertNotEmpty($created->getVersion());
		$this->assertStringContainsString('insert(', implode("\n", $this->queryLog));
		$this->assertCount(1, $this->statements());
		$this->assertInstanceOf(RegisterCreatedEvent::class, $this->dispatched[0] ?? null);
	}//end testCreateFromArrayFillsTheIdentityAndInserts()

	/**
	 * An update without a version bumps the stored patch version; one with a version keeps it.
	 *
	 * @return void
	 */
	public function testUpdateFromArrayBumpsThePatchVersionUnlessOneIsGiven(): void {
		self::store('1.4.9');
		$bumped = $this->mapper()->updateFromArray(20, ['title' => 'Zaken (nieuw)']);
		$this->assertSame('1.4.10', $bumped->getVersion());
		$this->assertSame('Zaken (nieuw)', $bumped->getTitle());
		$this->assertSame('zaken', $bumped->getSlug(), 'the stored slug stays');

		self::store('1.4.9');
		$this->assertSame('2.0.0', $this->mapper()->updateFromArray(20, ['title' => 'Zaken', 'version' => '2.0.0'])->getVersion());

		self::store(null);
		$this->assertSame('0.0.1', $this->mapper()->updateFromArray(20, ['title' => 'Zaken (nieuw)'])->getVersion(), 'no stored version counts from 0.0.0');
	}//end testUpdateFromArrayBumpsThePatchVersionUnlessOneIsGiven()
}//end class

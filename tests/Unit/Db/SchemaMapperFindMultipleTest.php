<?php

/**
 * SchemaMapper::findMultiple(): which ids it keeps, and what it passes on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandlerInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\DB\Exception as DbException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * findMultiple() keeps the order, skips ids that cannot be loaded, and lets other failures through.
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class SchemaMapperFindMultipleTest extends TestCase {

	/**
	 * Debug messages logged.
	 *
	 * @var list<string>
	 */
	private array $skipped = [];

	/**
	 * A schema mapper with find() stubbed and debug lines recorded.
	 *
	 * @return SchemaMapper&MockObject
	 */
	private function mapper(): SchemaMapper&MockObject {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(
			function (string $message, array $context=[]): void {
				$this->skipped[] = $message.' #'.$context['id'];
			}
		);

		return $this->getMockBuilder(SchemaMapper::class)
			->onlyMethods(['find', 'preloadFiltered', 'preloadUnfiltered'])
			->setConstructorArgs([
				$this->createMock(IDBConnection::class),
				new TenancyServices($this->createMock(OrganisationMapper::class), $this->createMock(IUserSession::class), $this->createMock(IGroupManager::class)),
				$this->createMock(IAppConfig::class),
				new SchemaMapperServices($this->createMock(IEventDispatcher::class), $this->createMock(PropertyValidatorHandlerInterface::class), $logger),
			])
			->getMock();
	}//end mapper()

	public function testUnloadableIdsAreSkippedAndTheRestKeepTheirOrder(): void {
		$mapper = $this->mapper();
		$mapper->method('find')->willReturnCallback(
			static function (int|string $id, ?array $_extend=[], bool $_rbac=true, bool $_multitenancy=true): Schema {
				if ($_extend !== [] || $_rbac !== true || $_multitenancy !== false) {
					throw new RuntimeException('arguments not passed on');
				}

				return match ($id) {
					2 => throw new DoesNotExistException('gone'),
					3 => throw new MultipleObjectsReturnedException('two'),
					4 => throw new DbException('db down'),
					default => (static function () use ($id): Schema {
						$schema = new Schema();
						$schema->setId((int) $id);
						return $schema;
					})(),
				};
			}
		);

		$found = $mapper->findMultiple([9, 2, 3, 4, 1], _multitenancy: false);

		$this->assertSame([9, 1], array_map(static fn (Schema $s): int => $s->getId(), $found));
		$this->assertSame(
			[
				'[SchemaMapper] findMultiple skips a schema id that could not be loaded #2',
				'[SchemaMapper] findMultiple skips a schema id that could not be loaded #3',
				'[SchemaMapper] findMultiple skips a schema id that could not be loaded #4',
			],
			$this->skipped
		);
	}//end testUnloadableIdsAreSkippedAndTheRestKeepTheirOrder()

	/**
	 * The ids are preloaded first, with or without the organisation filter as the read asks.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 */
	public function testTheIdsArePreloadedUnderTheFilterTheReadAsksFor(): void {
		$order  = [];
		$mapper = $this->mapper();
		$mapper->expects($this->once())->method('preloadUnfiltered')->with([5, '6', 'slug'])
			->willReturnCallback(static function () use (&$order): void {
				$order[] = 'preload';
			});
		$mapper->expects($this->never())->method('preloadFiltered');
		$mapper->method('find')->willReturnCallback(
			static function (int|string $id) use (&$order): Schema {
				$order[] = 'find '.$id;
				$schema = new Schema();
				$schema->setId((int) $id);
				return $schema;
			}
		);

		$mapper->findMultiple([5, '6', 'slug'], _rbac: false, _multitenancy: false);

		$this->assertSame(['preload', 'find 5', 'find 6', 'find slug'], $order);
	}//end testTheIdsArePreloadedUnderTheFilterTheReadAsksFor()

	/**
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 */
	public function testAFilteredReadPreloadsWithTheOrganisationFilter(): void {
		$mapper = $this->mapper();
		$mapper->expects($this->once())->method('preloadFiltered')->with([5, 6]);
		$mapper->expects($this->never())->method('preloadUnfiltered');
		$mapper->method('find')->willReturn(new Schema());

		$this->assertCount(2, $mapper->findMultiple([5, 6]));
	}//end testAFilteredReadPreloadsWithTheOrganisationFilter()

	public function testAnyOtherFailureIsThrown(): void {
		$mapper = $this->mapper();
		$mapper->method('find')->willThrowException(new RuntimeException('refused'));

		$this->expectExceptionMessage('refused');
		$mapper->findMultiple([1]);
	}//end testAnyOtherFailureIsThrown()
}//end class

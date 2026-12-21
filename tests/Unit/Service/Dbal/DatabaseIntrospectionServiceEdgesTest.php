<?php

/**
 * DatabaseIntrospectionService: the defensive edges of introspection — a table pick that is no list, system views, sampled booleans, and catalog reads that throw.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Dbal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Dbal;

use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\View;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionService;
use OCA\OpenRegister\Service\Dbal\ForeignKeyRelations;
use OCA\OpenRegister\Service\Dbal\TableRef;
use OCA\OpenRegister\Service\Dbal\ViewColumnSample;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

/**
 * The private units under test read only their arguments, so the service is
 * built without its collaborators.
 *
 * @covers \OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionService
 * @uses \OCA\OpenRegister\Service\Dbal\ViewColumnSample
 * @uses \OCA\OpenRegister\Service\Dbal\IntrospectionNames
 * @uses \OCA\OpenRegister\Service\Dbal\IntrospectedSchemaDefinition
 * @uses   \OCA\OpenRegister\Db\Source
 * @uses   \OCA\OpenRegister\Service\Dbal\TableRef
 */
class DatabaseIntrospectionServiceEdgesTest extends TestCase {

	/**
	 * Call a private unit.
	 *
	 * @param string            $method    The unit.
	 * @param array<int, mixed> $arguments Its arguments.
	 *
	 * @return mixed The result.
	 */
	private static function call(string $method, array $arguments): mixed {
		$service = (new ReflectionClass(DatabaseIntrospectionService::class))->newInstanceWithoutConstructor();

		return (new ReflectionMethod(DatabaseIntrospectionService::class, $method))->invokeArgs($service, $arguments);
	}//end call()

	/**
	 * Call a private unit of the foreign-key mapping.
	 *
	 * @param string            $method    The unit.
	 * @param array<int, mixed> $arguments Its arguments.
	 *
	 * @return mixed The result.
	 */
	private static function callRelations(string $method, array $arguments): mixed {
		$relations = (new ReflectionClass(ForeignKeyRelations::class))->newInstanceWithoutConstructor();

		return (new ReflectionMethod(ForeignKeyRelations::class, $method))->invokeArgs($relations, $arguments);
	}//end callRelations()

	/**
	 * A table pick that is no list picks nothing.
	 *
	 * @return void
	 */
	public function testATablePickThatIsNoListPicksNothing(): void {
		$source = new Source();
		$source->setAuthConfig(['driver' => 'pdo_sqlite', 'tables' => 'permits']);

		$this->assertSame([], self::call('chosenTables', [$source]));
	}//end testATablePickThatIsNoListPicksNothing()

	/**
	 * System views are left out; user views are listed in order.
	 *
	 * @return void
	 */
	public function testSystemViewsAreLeftOut(): void {
		$manager = $this->createMock(AbstractSchemaManager::class);
		$manager->method('listViews')->willReturn([new View('zz_report', 'SELECT 1'), new View('sqlite_stat_view', 'SELECT 1'), new View('aa_report', 'SELECT 1')]);

		$this->assertSame(['aa_report', 'zz_report'], self::call('userViewNames', [$manager]));
	}//end testSystemViewsAreLeftOut()

	/**
	 * A sampled boolean is a boolean property.
	 *
	 * @return void
	 */
	public function testASampledBooleanIsABoolean(): void {
		$this->assertSame(['type' => 'boolean'], (new ViewColumnSample(logger: new NullLogger()))->sampledValueType(value: true));
		$this->assertSame(['type' => 'number'], (new ViewColumnSample(logger: new NullLogger()))->sampledValueType(value: 1.5));
	}//end testASampledBooleanIsABoolean()

	/**
	 * A table that cannot be introspected has no primary key, and its foreign keys cannot be listed either.
	 *
	 * @return void
	 */
	public function testCatalogReadsThatThrowGiveNothing(): void {
		$manager = $this->createMock(AbstractSchemaManager::class);
		$manager->method('introspectTable')->willThrowException(new RuntimeException('permission denied'));
		$manager->method('listTableForeignKeys')->willThrowException(new RuntimeException('permission denied'));

		$this->assertSame([], self::call('primaryKeyColumns', [$manager, new TableRef(name: 'permits', isView: false)]));
		$this->assertSame([], self::callRelations('foreignKeysFor', [$manager, 'permits']));
	}//end testCatalogReadsThatThrowGiveNothing()

	/**
	 * A relation keeps the format the column already had.
	 *
	 * @return void
	 */
	public function testARelationKeepsAnExistingFormat(): void {
		$this->assertSame(
			['type' => 'string', '$ref' => 'owners', 'objectConfiguration' => ['handling' => 'related-object'], 'format' => 'uuid'],
			self::callRelations('relationProperty', ['owners', 'uuid'])
		);
	}//end testARelationKeepsAnExistingFormat()
}//end class

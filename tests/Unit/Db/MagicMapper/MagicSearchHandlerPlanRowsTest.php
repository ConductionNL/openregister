<?php

/**
 * The rows a query plan read from one table become the same objects the list path returns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\PostgreSQL120Platform;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\TableSearch;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

class MagicSearchHandlerPlanRowsTest extends TestCase {

	/**
	 * The search handler on a PostgreSQL connection double.
	 *
	 * @var MagicSearchHandler
	 */
	private MagicSearchHandler $search;

	protected function setUp(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$db     = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(PostgreSQL120Platform::class));

		$this->search = new MagicSearchHandler(
			db: $db,
			logger: $logger,
			rbacHandler: $this->createMock(MagicRbacHandler::class),
			organizationHandler: $this->createMock(MagicOrganizationHandler::class),
			schemaTypeConverter: new SchemaTypeConverter(),
			dateTimeNormalizer: new DateTimeNormalizer($logger),
			relatedRows: $this->createMock(RelatedRowQueryApplier::class)
		);
	}//end setUp()

	/**
	 * Register 27 with schema 42, which has a string name and an integer age.
	 *
	 * @return TableSearch
	 */
	private function tableSearch(): TableSearch {
		$register = new Register();
		$register->setId(27);
		$schema = new Schema();
		$schema->setId(42);
		$schema->setProperties(['name' => ['type' => 'string'], 'age' => ['type' => 'integer']]);

		return new TableSearch(table: new RegisterSchema(register: $register, schema: $schema), tableName: 'openregister_table_27_42');
	}//end tableSearch()

	public function testEachRowBecomesAnObjectOfItsRegisterAndSchema(): void {
		$objects = $this->search->objectsFromPlanRows(
			rows: [
				['_uuid' => 'u-1', '_id' => 1, 'name' => 'Jan', 'age' => '41'],
				['_uuid' => 'u-2', '_id' => 2, 'name' => 'Piet', 'age' => null],
			],
			search: $this->tableSearch()
		);

		$this->assertCount(2, $objects);
		$this->assertSame('u-1', $objects[0]->getUuid());
		$this->assertSame('27', $objects[0]->getRegister());
		$this->assertSame('42', $objects[0]->getSchema());
		$this->assertSame('Jan', $objects[0]->getObject()['name']);
		$this->assertSame(41, $objects[0]->getObject()['age'], 'a column is read as its schema property type');
		$this->assertSame('u-2', $objects[1]->getUuid());
	}//end testEachRowBecomesAnObjectOfItsRegisterAndSchema()

	public function testNoRowsAreNoObjects(): void {
		$this->assertSame([], $this->search->objectsFromPlanRows(rows: [], search: $this->tableSearch()));
	}//end testNoRowsAreNoObjects()

	public function testAPlanReadIgnoresNoFilterOfAnEarlierSearch(): void {
		(new ReflectionProperty(MagicSearchHandler::class, 'ignoredFilters'))->setValue($this->search, ['catalogus']);

		$this->search->objectsFromPlanRows(rows: [], search: $this->tableSearch());

		$this->assertSame([], $this->search->getIgnoredFilters());
	}//end testAPlanReadIgnoresNoFilterOfAnEarlierSearch()
}//end class

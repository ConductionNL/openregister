<?php

/**
 * OwnedObjectsExport: the objects a person owns, for their Article 20 export.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\User
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\User;

use OCA\OpenRegister\Db\MagicMapper\MagicCrossTableReaderInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableLocatorInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\User\OwnedObjectsExport;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Owner filter, every table and organisation, read rules on, failure answers empty.
 */
final class OwnedObjectsExportTest extends TestCase {

	private MagicTableLocatorInterface&MockObject $tables;

	private MagicCrossTableReaderInterface&MockObject $reader;

	private RegisterMapperInterface&MockObject $registers;

	private SchemaMapperInterface&MockObject $schemas;

	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->tables = $this->createMock(MagicTableLocatorInterface::class);
		$this->reader = $this->createMock(MagicCrossTableReaderInterface::class);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	private function export(): OwnedObjectsExport {
		return new OwnedObjectsExport($this->tables, $this->reader, $this->registers, $this->schemas, $this->logger);
	}//end export()

	private function entity(string $class, int $id): Register|Schema {
		$entity = new $class();
		$entity->setId($id);
		return $entity;
	}//end entity()

	public function testItSearchesEveryTableOfEveryOrganisationForTheOwnerWithReadRulesOn(): void {
		$this->tables->method('getAllRegisterSchemaPairs')->willReturn(
			[['registerId' => 1, 'schemaId' => 10], ['registerId' => 1, 'schemaId' => 11], ['registerId' => 2, 'schemaId' => 99]]
		);
		$this->registers->method('findMultipleOptimized')->with([1, 2])->willReturn([$this->entity(Register::class, 1)]);
		$this->schemas->method('findMultipleOptimized')->with([10, 11, 99])
			->willReturn([$this->entity(Schema::class, 10), $this->entity(Schema::class, 11)]);

		$object = $this->createMock(ObjectEntity::class);
		$object->method('jsonSerialize')->willReturn(['id' => 'a184fccf', '@self' => ['owner' => 'zoe']]);

		$this->reader->expects($this->once())->method('searchAcrossMultipleTables')->willReturnCallback(
			function (array $query, array $pairs) use ($object): array {
				$this->assertSame(['owner' => 'zoe'], $query['@self']);
				$this->assertSame(OwnedObjectsExport::LIMIT, $query['_limit']);
				$this->assertTrue($query['_rbac']);
				$this->assertFalse($query['_multitenancy']);
				$this->assertSame([[1, 10], [1, 11]], array_map(static fn (array $p): array => [$p['register']->getId(), $p['schema']->getId()], $pairs));
				return [$object];
			}
		);

		$this->assertSame([['id' => 'a184fccf', '@self' => ['owner' => 'zoe']]], $this->export()->forUser('zoe'));
	}//end testItSearchesEveryTableOfEveryOrganisationForTheOwnerWithReadRulesOn()

	public function testNoTablesAndNoUserMeanNoObjects(): void {
		$this->tables->method('getAllRegisterSchemaPairs')->willReturn([]);
		$this->reader->expects($this->never())->method('searchAcrossMultipleTables');

		$this->assertSame([], $this->export()->forUser('zoe'));
		$this->assertSame([], $this->export()->forUser(''));
	}//end testNoTablesAndNoUserMeanNoObjects()

	public function testAFailedSearchIsLoggedAndAnswersEmpty(): void {
		$this->tables->method('getAllRegisterSchemaPairs')->willThrowException(new RuntimeException('information_schema locked'));
		$this->logger->expects($this->once())->method('warning')
			->with('[OwnedObjectsExport] Could not collect the owned objects: information_schema locked', $this->anything());

		$this->assertSame([], $this->export()->forUser('zoe'));
	}//end testAFailedSearchIsLoggedAndAnswersEmpty()
}//end class

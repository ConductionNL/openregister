<?php

/**
 * A bulk save starts clean: no folder verdict and no pending schema from before it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\SaveObjects;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Object\ValidationHandler;
use OCA\OpenRegister\Service\Object\ValidateObjectInterface;
use OCA\OpenRegister\Service\Object\SaveObjectInterface;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectSaveServices;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectStorageServices;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderAccessInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionProperty;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;

/**
 * @covers \OCA\OpenRegister\Service\ObjectService
 * @uses   \OCA\OpenRegister\Db\Register
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Service\Object\BulkCacheInvalidator
 * @uses   \OCA\OpenRegister\Service\Object\SavedScopeIds
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions
 * @uses \OCA\OpenRegister\Service\Object\AccessFlags
 */
class ObjectServiceBulkSaveContextTest extends TestCase {

	/**
	 * The schema the bulk save ran under.
	 *
	 * @var Schema|null
	 */
	private ?Schema $savedUnder = null;

	/**
	 * A real ObjectService holding a ref an earlier caller left behind.
	 *
	 * @param FileService $files  The file service.
	 * @param Schema|null $schema The schema the service is anchored to.
	 *
	 * @return ObjectService
	 */
	private function service(FileService $files, ?Schema $schema = null): ObjectService {
		$bulk = $this->createMock(SaveObjects::class);
		$bulk->method('saveObjects')->willReturnCallback(
			function (array $objects, BulkSaveOptions $options): array {
				$this->savedUnder = $options->defaults->schema;
				return ['statistics' => []];
			}
		);

		$service = (new ReflectionClass(ObjectService::class))->newInstanceWithoutConstructor();
		$values  = [
			'save'               => new ObjectSaveServices(
				saveHandler: $this->createMock(originalClassName: SaveObjectInterface::class),
				saveObjectsHandler: $bulk,
				validateHandler: $this->createMock(originalClassName: ValidateObjectInterface::class),
				validationHandler: $this->createMock(originalClassName: ValidationHandler::class)
			),
			'currentSchema'      => $schema,
			'storage'            => new ObjectStorageServices(
				fileService: $files,
				cacheHandler: $this->createMock(originalClassName: CacheHandlerInterface::class),
				objectSourceRegistry: $this->createMock(originalClassName: ObjectSourceRegistry::class)
			),
			'logger'             => $this->createMock(LoggerInterface::class),
			'currentSchemaRef'   => 'a-schema-of-an-earlier-caller',
		];
		foreach ($values as $name => $value) {
			(new ReflectionProperty(ObjectService::class, $name))->setValue($service, $value);
		}

		return $service;
	}//end service()

	public function testAPendingSchemaRefDoesNotCostTheBulkSaveItsSchema(): void {
		$schema   = new Schema();
		$register = new Register();
		$register->setId(1);

		$this->service($this->createMock(FileService::class), $schema)->saveObjects(objects: [], options: new BulkSaveOptions(defaults: new BulkBatchDefaults(register: $register)));

		$this->assertSame($schema, $this->savedUnder);
	}//end testAPendingSchemaRefDoesNotCostTheBulkSaveItsSchema()

	public function testTheFolderVerdictsOfEarlierWritesAreDropped(): void {
		$files = $this->createMock(FileService::class);
		$files->expects($this->once())->method('resetFolderAccessRevalidationCache');

		$this->service($files)->saveObjects(objects: []);
	}//end testTheFolderVerdictsOfEarlierWritesAreDropped()
}//end class

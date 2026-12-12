<?php

declare(strict_types=1);

/**
 * The unique-field check leaves the object being updated out of its counts.
 *
 * Pins the filters the check hands the mapper: on an update both counts carry
 * a `ne` on `@self.uuid`, on a create they are what they were. The search
 * handler's side of that contract, the `ne` reaching SQL, is pinned in
 * MagicSearchHandlerMetadataOperatorTest.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @covers \OCA\OpenRegister\Service\Object\ValidateObject
 * @covers \OCA\OpenRegister\Service\Object\UniqueFieldScope
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Object\ValidationLookups;
use OCA\OpenRegister\Service\Object\ValidationSchemaSource;
use OCA\OpenRegister\Service\OrganisationContext;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\IUserManager;
use Opis\JsonSchema\ValidationResult;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class UniqueFieldOnUpdateTest extends TestCase {

	private const UPDATED = '11111111-1111-4111-8111-111111111111';

	private const ORGANISATION = 'org-a';

	private MagicMapper&MockObject $mapper;

	private ValidateObject $validator;

	private Schema $schema;

	protected function setUp(): void {
		parent::setUp();

		$this->schema = new Schema();
		$this->schema->setId(7);
		$this->schema->setSlug('permit');
		$this->schema->setProperties(['code' => ['type' => 'string']]);
		$this->schema->setConfiguration(['unique' => 'code']);

		$this->mapper = $this->createMock(MagicMapper::class);

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('getBaseUrl')->willReturn('http://localhost');
		$this->validator = new ValidateObject(
			schemas: new ValidationSchemaSource(
				config: $this->createMock(IAppConfig::class),
				schemaMapper: $this->createMock(SchemaMapper::class),
				urlGenerator: $urlGenerator
			),
			lookups: new ValidationLookups(objectMapper: $this->mapper, userManager: $this->createMock(IUserManager::class)),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * On an update the count asks for every holder of the value except the object itself.
	 *
	 * @return void
	 */
	public function testAnUpdateCountsEveryHolderButTheObjectItself(): void {
		$this->mapper->expects($this->once())
			->method('countAll')
			->with(
				[
					'code'          => 'A-1',
					'@self'         => ['organisation' => ['isnull' => true], 'uuid' => ['ne' => self::UPDATED]],
					'_rbac'         => false,
					'_multitenancy' => false,
				],
				$this->schema
			)
			->willReturn(0);

		$result = $this->validator->validateObject(object: ['code' => 'A-1'], schema: $this->schema, uuid: self::UPDATED);

		self::assertInstanceOf(ValidationResult::class, $result);
		self::assertTrue($result->isValid());
	}//end testAnUpdateCountsEveryHolderButTheObjectItself()

	/**
	 * Inside an organisation context the count of rows without an organisation leaves the object out too.
	 *
	 * @return void
	 */
	public function testTheOrganisationlessCountLeavesTheObjectOutToo(): void {
		$this->mapper->expects($this->once())
			->method('countAll')
			->with(
				[
					'code'          => 'A-1',
					'@self'         => [
						'organisation' => ['in' => [self::ORGANISATION], 'orNull' => true],
						'uuid'         => ['ne' => self::UPDATED],
					],
					'_rbac'         => false,
					'_multitenancy' => false,
				],
				$this->schema
			)
			->willReturn(0);
		$this->mapper->expects($this->once())
			->method('countOrganisationless')
			->with(['code' => 'A-1', '@self' => ['uuid' => ['ne' => self::UPDATED]]], $this->schema)
			->willReturn(0);

		$result = OrganisationContext::run(
			organisationUuid: self::ORGANISATION,
			operation: fn (): ValidationResult => $this->validator->validateObject(
				object: ['code' => 'A-1'],
				schema: $this->schema,
				uuid: self::UPDATED
			)
		);

		self::assertTrue($result->isValid());
	}//end testTheOrganisationlessCountLeavesTheObjectOutToo()

	/**
	 * The control: without an object to leave out, both counts get the filters a create always got.
	 *
	 * @return void
	 */
	public function testACreateCountsEveryHolder(): void {
		$this->mapper->expects($this->once())
			->method('countAll')
			->with(
				[
					'code'          => 'A-1',
					'@self'         => ['organisation' => ['in' => [self::ORGANISATION], 'orNull' => true]],
					'_rbac'         => false,
					'_multitenancy' => false,
				],
				$this->schema
			)
			->willReturn(0);
		$this->mapper->expects($this->once())
			->method('countOrganisationless')
			->with(['code' => 'A-1'], $this->schema)
			->willReturn(0);

		$result = OrganisationContext::run(
			organisationUuid: self::ORGANISATION,
			operation: fn (): ValidationResult => $this->validator->validateObject(object: ['code' => 'A-1'], schema: $this->schema)
		);

		self::assertTrue($result->isValid());
	}//end testACreateCountsEveryHolder()
}//end class

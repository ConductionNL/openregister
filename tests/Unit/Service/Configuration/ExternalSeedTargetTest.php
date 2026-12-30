<?php

/**
 * Unit tests for ExternalSeedTarget: a seed naming another app's configuration is pointed at its register and schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Configuration\ExternalSeedTarget;
use OCA\OpenRegister\Service\Configuration\SeedDataObject;
use OCA\OpenRegister\Service\Configuration\SeedImport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Locks how ExternalSeedTarget redirects a seed object, and when it leaves it alone.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(ExternalSeedTarget::class)]
#[UsesClass(SeedDataObject::class)]
#[UsesClass(SeedImport::class)]
#[UsesClass(SchemaCatalog::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ExternalSeedTargetTest extends TestCase
{

	/** @var RegisterMapperInterface&MockObject The register mapper double. */
	private RegisterMapperInterface&MockObject $registerMapper;

	/** @var SchemaMapperInterface&MockObject The schema mapper double. */
	private SchemaMapperInterface&MockObject $schemaMapper;

	/** @var LoggerInterface&MockObject The logger double. */
	private LoggerInterface&MockObject $logger;

	/** @var ExternalSeedTarget The class under test. */
	private ExternalSeedTarget $target;

	/** @var SeedImport The seed pass, positioned on schema 5 in register 4. */
	private SeedImport $seed;

	protected function setUp(): void {
		parent::setUp();
		$this->registerMapper = $this->createMock(RegisterMapperInterface::class);
		$this->schemaMapper = $this->createMock(SchemaMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->target = new ExternalSeedTarget(
			catalog: new SchemaCatalog(
				registers: $this->registerMapper,
				schemas: $this->schemaMapper,
				tables: $this->createMock(MagicMapperInterface::class)
			),
			logger: $this->logger
		);

		$result = [];
		$this->seed = new SeedImport(configData: [], result: $result);
		$this->seed->schemaSlug = 'page';
		$this->seed->schema = self::schema(5, 'Page');
		$this->seed->targetRegister = self::register(4, 'Own');
		$this->seed->targetRegisterId = 4;
	}//end setUp()

	private static function register(int $id, string $title): Register {
		$register = new Register();
		$register->setId($id);
		$register->setTitle($title);
		return $register;
	}//end register()

	private static function schema(int $id, string $title): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setTitle($title);
		return $schema;
	}//end schema()

	private function object(array $self): SeedDataObject {
		return new SeedDataObject(data: ['title' => 'Home', '@self' => $self], seed: $this->seed);
	}//end object()

	public function testAnObjectWithoutAConfigurationIsLeftAlone(): void {
		$this->registerMapper->expects($this->never())->method('getSlugToIdMap');
		$this->schemaMapper->expects($this->never())->method('findBySlug');
		$object = $this->object(['register' => 'catalogus', 'schema' => 'organisatie']);

		$this->target->resolve(seed: $this->seed, object: $object);

		$this->assertSame(4, $object->registerId);
		$this->assertSame(5, $object->schema->getId());
	}//end testAnObjectWithoutAConfigurationIsLeftAlone()

	public function testTheNamedRegisterAndSchemaAreUsed(): void {
		$this->registerMapper->method('getSlugToIdMap')->willReturn(['catalogus' => 9]);
		$this->registerMapper->expects($this->once())->method('find')->with(9, false, false)->willReturn(self::register(9, 'Catalogus'));
		$this->schemaMapper->expects($this->once())->method('findBySlug')->willReturn([self::schema(12, 'Organisatie'), self::schema(13, 'Other')]);
		$object = $this->object(['configuration' => 'https://example.org/c.json', 'register' => 'catalogus', 'schema' => 'organisatie']);

		$this->target->resolve(seed: $this->seed, object: $object);

		$this->assertSame(9, $object->registerId);
		$this->assertSame('Catalogus', $object->register->getTitle());
		$this->assertSame(12, $object->schema->getId());
	}//end testTheNamedRegisterAndSchemaAreUsed()

	public function testUnknownSlugsKeepTheCurrentTargetWithAWarning(): void {
		$this->registerMapper->method('getSlugToIdMap')->willReturn(['other' => 2]);
		$this->registerMapper->expects($this->never())->method('find');
		$this->schemaMapper->method('findBySlug')->willReturn([]);
		$this->logger->expects($this->exactly(2))->method('warning');
		$object = $this->object(['configuration' => 'c', 'register' => 'catalogus', 'schema' => 'organisatie']);

		$this->target->resolve(seed: $this->seed, object: $object);

		$this->assertSame(4, $object->registerId);
		$this->assertSame(5, $object->schema->getId());
	}//end testUnknownSlugsKeepTheCurrentTargetWithAWarning()

	public function testALookupFailureIsLoggedAndTheTargetKept(): void {
		$this->registerMapper->method('getSlugToIdMap')->willThrowException(new RuntimeException('db down'));
		$this->schemaMapper->method('findBySlug')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->exactly(2))->method('error');
		$object = $this->object(['configuration' => 'c', 'register' => 'catalogus', 'schema' => 'organisatie']);

		$this->target->resolve(seed: $this->seed, object: $object);

		$this->assertSame(4, $object->registerId);
		$this->assertSame(5, $object->schema->getId());
	}//end testALookupFailureIsLoggedAndTheTargetKept()

	public function testOnlyTheSlugsThatAreNamedAreLookedUp(): void {
		$this->registerMapper->expects($this->never())->method('getSlugToIdMap');
		$this->schemaMapper->expects($this->once())->method('findBySlug')->willReturn([self::schema(12, 'Organisatie')]);
		$object = $this->object(['configuration' => 'c', 'schema' => 'organisatie']);

		$this->target->resolve(seed: $this->seed, object: $object);

		$this->assertSame(4, $object->registerId);
		$this->assertSame(12, $object->schema->getId());
	}//end testOnlyTheSlugsThatAreNamedAreLookedUp()
}//end class

<?php

/**
 * Unit tests for SeedSlugs: the slug a seed is looked up and stored by, and its suffixed copy.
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
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Configuration\SeedDataObject;
use OCA\OpenRegister\Service\Configuration\SeedImport;
use OCA\OpenRegister\Service\Configuration\SeedSlugs;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler;
use OCA\OpenRegister\Service\Object\SaveObject\SlugRequest;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Locks the seed slug rules SeedSlugs took over from ImportHandler.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
#[CoversClass(SeedSlugs::class)]
#[UsesClass(SeedDataObject::class)]
#[UsesClass(SeedImport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class SeedSlugsTest extends TestCase
{

	/** @var ObjectSlugHandler&MockObject The slug handler double. */
	private ObjectSlugHandler&MockObject $slugHandler;

	/** @var MagicMapperInterface&MockObject The object mapper double. */
	private MagicMapperInterface&MockObject $mapper;

	protected function setUp(): void {
		parent::setUp();
		$this->slugHandler = $this->createMock(ObjectSlugHandler::class);
		$this->mapper = $this->createMock(MagicMapperInterface::class);
	}//end setUp()

	/**
	 * A schema with the given configuration and properties.
	 *
	 * @param array $configuration The schema configuration.
	 * @param array $properties    The declared properties.
	 *
	 * @return Schema The schema.
	 */
	private static function schema(array $configuration = [], array $properties = []): Schema {
		$schema = new Schema();
		$schema->setId(5);
		$schema->setConfiguration($configuration);
		$schema->setProperties($properties);
		return $schema;
	}//end schema()

	/**
	 * A seed object in register 4 (or none) and the given schema.
	 *
	 * @param array       $data     The seed data.
	 * @param Schema      $schema   The schema it is imported into.
	 * @param bool        $register Whether it has a register.
	 * @param string|null $slug     The slug the seed carries.
	 *
	 * @return SeedDataObject The seed object.
	 */
	private static function seed(array $data, Schema $schema, bool $register = true, ?string $slug = null): SeedDataObject {
		$result = [];
		$import = new SeedImport(configData: [], result: $result);
		$import->schema = $schema;
		if ($register === true) {
			$import->targetRegister = new Register();
			$import->targetRegister->setId(4);
		}

		$object = new SeedDataObject(data: $data, seed: $import);
		$object->slug = $slug;
		return $object;
	}//end seed()

	public function testMetadataKeysAreDroppedUnlessTheSchemaDeclaresThem(): void {
		$data = ['uuid' => 'u', 'slug' => 's', 'title' => 't'];

		$this->assertSame(['title' => 't'], SeedSlugs::withoutSeedMetadataKeys(objectData: $data, schema: self::schema()));
		$this->assertSame(
			['slug' => 's', 'title' => 't'],
			SeedSlugs::withoutSeedMetadataKeys(objectData: $data, schema: self::schema(properties: ['slug' => ['type' => 'string']]))
		);
	}//end testMetadataKeysAreDroppedUnlessTheSchemaDeclaresThem()

	public function testWithoutManagedSlugsTheSeedIsLookedUpByItsOwnSlug(): void {
		$seed = self::seed(['title' => 'School De Linde'], self::schema(), slug: 'School De Linde');

		$this->assertSame('School De Linde', (new SeedSlugs(slugHandler: null, routingMapper: null))->seedLookupSlug(object: $seed));

		$this->slugHandler->method('isManaged')->willReturn(false);
		$this->assertSame('School De Linde', (new SeedSlugs(slugHandler: $this->slugHandler, routingMapper: null))->seedLookupSlug(object: $seed));
	}//end testWithoutManagedSlugsTheSeedIsLookedUpByItsOwnSlug()

	public function testWithManagedSlugsTheSeedIsLookedUpByTheCandidateTheSaveUses(): void {
		$this->slugHandler->method('isManaged')->willReturn(true);
		$this->slugHandler->method('clientCandidate')->willReturnCallback(fn (?string $slug): ?string => $slug === null ? null : 'client-' . $slug);
		$this->slugHandler->method('candidate')->willReturnCallback(
			fn (array $objectData): ?string => isset($objectData['title']) === true ? 'derived-' . $objectData['title'] : null
		);
		$slugs = new SeedSlugs(slugHandler: $this->slugHandler, routingMapper: null);

		$this->assertSame('client-home', $slugs->seedLookupSlug(object: self::seed(['slug' => 'home', 'title' => 'x'], self::schema(), slug: 'raw')));
		$this->assertSame('derived-x', $slugs->seedLookupSlug(object: self::seed(['slug' => '  ', 'title' => 'x'], self::schema(), slug: 'raw')));
		$this->assertSame('raw', $slugs->seedLookupSlug(object: self::seed([], self::schema(), slug: 'raw')));
	}//end testWithManagedSlugsTheSeedIsLookedUpByTheCandidateTheSaveUses()

	public function testTheSlugIsSetDirectlyWithoutAHandlerAndThroughTheHandlerWithOne(): void {
		$entity = new ObjectEntity();
		(new SeedSlugs(slugHandler: null, routingMapper: null))->applySeedSlug(entity: $entity, object: self::seed([], self::schema(), slug: 'plain'));
		$this->assertSame('plain', $entity->getSlug());

		$this->slugHandler->expects($this->once())->method('applyOnSeed')->with(
			$this->callback(fn (SlugRequest $request): bool => $request->clientSlug === 'asked' && $request->entity === $entity)
		);
		(new SeedSlugs(slugHandler: $this->slugHandler, routingMapper: null))->applySeedSlug(
			entity: $entity,
			object: self::seed(['slug' => 'asked'], self::schema(), slug: 'plain')
		);
	}//end testTheSlugIsSetDirectlyWithoutAHandlerAndThroughTheHandlerWithOne()

	public function testAFoundSeedOrOneThatCannotBeSuffixedSkipsTheSuffixedLookup(): void {
		$this->mapper->expects($this->never())->method('findSlugsByPrefix');
		$slugs = new SeedSlugs(slugHandler: $this->slugHandler, routingMapper: $this->mapper);
		$found = new ObjectEntity();
		$suffixing = self::schema(configuration: ['objectSlugSuffix' => true]);

		$this->assertSame($found, $slugs->orSuffixedSeed(found: $found, object: self::seed(['slug' => 'home'], $suffixing)));
		$this->assertNull($slugs->orSuffixedSeed(found: null, object: self::seed(['uuid' => 'u-1'], $suffixing)));
		$this->assertNull($slugs->orSuffixedSeed(found: null, object: self::seed(['slug' => 'home'], $suffixing, register: false)));

		$this->slugHandler->method('isManaged')->willReturn(true);
		$this->assertNull($slugs->orSuffixedSeed(found: null, object: self::seed(['slug' => 'home'], self::schema())));
		$this->assertNull(
			(new SeedSlugs(slugHandler: $this->slugHandler, routingMapper: null))->orSuffixedSeed(found: null, object: self::seed(['slug' => 'home'], $suffixing))
		);
	}//end testAFoundSeedOrOneThatCannotBeSuffixedSkipsTheSuffixedLookup()

	public function testTheFirstLiveSuffixedCopyIsFound(): void {
		$this->slugHandler->method('isManaged')->willReturn(true);
		$this->slugHandler->method('clientCandidate')->willReturn('home');
		$this->slugHandler->method('withSuffix')->willReturn('home-00000000000000');
		$this->slugHandler->method('isSuffixOf')->willReturnCallback(fn (string $slug): bool => $slug !== 'home-other');
		$this->mapper->expects($this->once())->method('findSlugsByPrefix')->willReturnCallback(
			function (mixed $table, string $prefix): array {
				$this->assertSame('home-', $prefix);
				return [
					['slug' => 'home-other', 'uuid' => 'skipped'],
					['slug' => 'home-20260101000000', 'uuid' => 'gone'],
					['slug' => 'home-20260102000000', 'uuid' => 'live'],
				];
			}
		);
		$live = new ObjectEntity();
		$this->mapper->method('find')->willReturnCallback(
			function (mixed $identifier) use ($live): ObjectEntity {
				$this->assertNotSame('skipped', $identifier);
				if ($identifier === 'gone') {
					throw new DoesNotExistException('gone');
				}

				return $live;
			}
		);

		$slugs = new SeedSlugs(slugHandler: $this->slugHandler, routingMapper: $this->mapper);

		$this->assertSame(
			$live,
			$slugs->orSuffixedSeed(found: null, object: self::seed(['slug' => 'home'], self::schema(configuration: ['objectSlugSuffix' => true])))
		);
	}//end testTheFirstLiveSuffixedCopyIsFound()
}//end class

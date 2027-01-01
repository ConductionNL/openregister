<?php

/**
 * Unit tests for OwnUnlinkedSchemas.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\Configuration\OwnUnlinkedSchemas;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * An import adopts the newest schema with the exact slug that its own app wrote and no register links.
 *
 *
 * @spec openspec/specs/schema-import/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Configuration\OwnUnlinkedSchemas::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class OwnUnlinkedSchemasTest extends TestCase {

	/**
	 * A schema with an id, a slug, an app and a version.
	 *
	 * @param int         $id      The id.
	 * @param string      $slug    The slug.
	 * @param string|null $app     The app that wrote it.
	 * @param string|null $version The version.
	 *
	 * @return Schema
	 */
	private static function schema(int $id, string $slug, ?string $app, ?string $version): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		$schema->setApplication($app);
		$schema->setVersion($version);
		return $schema;
	}//end schema()

	/**
	 * The finder over a slug search that answers the given schemas, where the given ids are linked to a register.
	 *
	 * @param list<Schema>|RuntimeException $found  What the slug search answers, or throws.
	 * @param list<int>                     $linked The schema ids a register holds.
	 *
	 * @return OwnUnlinkedSchemas
	 */
	private function finder(array|RuntimeException $found, array $linked=[]): OwnUnlinkedSchemas {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		if ($found instanceof RuntimeException) {
			$schemas->method('findBySlug')->willThrowException($found);
		} else {
			$schemas->method('findBySlug')->willReturn($found);
		}

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('getAllRegisterIdsWithSchema')->willReturnCallback(
			static fn (int $id): array => in_array($id, $linked, true) === true ? [1] : []
		);
		$catalog = $this->createStub(RegisterSchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemas);
		$catalog->method('registers')->willReturn($registers);

		return new OwnUnlinkedSchemas(catalog: $catalog);
	}//end finder()

	/**
	 * Of the app's own unlinked schemas with the exact slug, the newest version is adopted.
	 *
	 * @return void
	 */
	public function testTheNewestOwnUnlinkedSchemaIsAdopted(): void {
		$finder = $this->finder(
			[
				self::schema(1, 'zaak', 'zaakapp', '1.2.0'),
				self::schema(2, 'zaak', 'zaakapp', '1.10.0'),
				self::schema(3, 'zaak', 'otherapp', '9.0.0'),
				self::schema(4, 'zaak', 'zaakapp', '2.0.0'),
				self::schema(5, 'zaak-oud', 'zaakapp', '5.0.0'),
			],
			linked: [4]
		);

		$this->assertSame(2, $finder->findOwnUnlinkedSchema(slug: 'zaak', appId: 'zaakapp')?->getId());
	}//end testTheNewestOwnUnlinkedSchemaIsAdopted()

	/**
	 * A schema without a version counts as version 0, so any versioned candidate wins over it.
	 *
	 * @return void
	 */
	public function testAnUnversionedSchemaLosesToAVersionedOne(): void {
		$finder = $this->finder([self::schema(1, 'zaak', 'zaakapp', null), self::schema(2, 'zaak', 'zaakapp', '0.1.0')]);

		$this->assertSame(2, $finder->findOwnUnlinkedSchema(slug: 'zaak', appId: 'zaakapp')?->getId());
	}//end testAnUnversionedSchemaLosesToAVersionedOne()

	/**
	 * Without an app id or a slug, with only linked or foreign schemas, or when the search fails, nothing is adopted.
	 *
	 * @return void
	 */
	public function testNothingIsAdoptedWithoutAnOwnUnlinkedSchema(): void {
		$own = [self::schema(1, 'zaak', 'zaakapp', '1.0.0')];

		$this->assertNull($this->finder($own)->findOwnUnlinkedSchema(slug: 'zaak', appId: null));
		$this->assertNull($this->finder($own)->findOwnUnlinkedSchema(slug: 'zaak', appId: ''));
		$this->assertNull($this->finder($own)->findOwnUnlinkedSchema(slug: '', appId: 'zaakapp'));
		$this->assertNull($this->finder($own, linked: [1])->findOwnUnlinkedSchema(slug: 'zaak', appId: 'zaakapp'));
		$this->assertNull($this->finder($own)->findOwnUnlinkedSchema(slug: 'zaak', appId: 'otherapp'));
		$this->assertNull($this->finder(new RuntimeException('down'))->findOwnUnlinkedSchema(slug: 'zaak', appId: 'zaakapp'));
	}//end testNothingIsAdoptedWithoutAnOwnUnlinkedSchema()
}//end class

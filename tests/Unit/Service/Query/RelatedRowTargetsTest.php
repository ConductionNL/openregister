<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandlerInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Query\RelatedRowFilter;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowTargets;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The schema and register a related-row filter points at.
 *
 * @covers \OCA\OpenRegister\Service\Query\RelatedRowTargets
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowLookups
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowFilter
 */
final class RelatedRowTargetsTest extends TestCase {

	/**
	 * A resolver over a schema mapper answering the given slugs and ids.
	 *
	 * @param array<string, list<Schema>>  $bySlug   Schemas per slug.
	 * @param array<int|string, Schema>    $byId     Schemas per id.
	 * @param RegisterMapperInterface|null $registers The register mapper, if any.
	 *
	 * @return RelatedRowTargets
	 */
	private function targets(array $bySlug = [], array $byId = [], ?RegisterMapperInterface $registers = null): RelatedRowTargets {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findBySlug')->willReturnCallback(static fn (string $slug): array => ($bySlug[$slug] ?? []));
		$schemas->method('find')->willReturnCallback(static function ($id) use ($byId): Schema {
			if (isset($byId[$id]) === false) {
				throw new RuntimeException('not found');
			}

			return $byId[$id];
		});

		return new RelatedRowTargets(
			lookups: new RelatedRowLookups(
				schemaMapper: $schemas,
				tableHandler: $this->createMock(MagicTableHandlerInterface::class),
				registerMapper: $registers
			),
			logger: new NullLogger()
		);
	}//end targets()

	/**
	 * A register with an id.
	 *
	 * @param int $id The id.
	 *
	 * @return Register
	 */
	private static function register(int $id): Register {
		$register = new Register();
		$register->setId($id);
		return $register;
	}//end register()

	/**
	 * A schema with an id.
	 *
	 * @param int $id The id.
	 *
	 * @return Schema
	 */
	private static function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		return $schema;
	}//end schema()

	/**
	 * A filter naming a register.
	 *
	 * @param string|null $register The register it names.
	 *
	 * @return RelatedRowFilter
	 */
	private static function filter(?string $register): RelatedRowFilter {
		return new RelatedRowFilter(schema: 'person', foreignKey: 'owner', conditions: [], register: $register);
	}//end filter()

	/**
	 * Without a named register, or naming the outer one, the outer register is used.
	 *
	 * @return void
	 */
	public function testTheOuterRegisterServesAFilterThatNamesNoOther(): void {
		$outer = self::register(3);

		$this->assertSame($outer, $this->targets()->registerFor(outer: $outer, filter: self::filter(null)));
		$this->assertSame($outer, $this->targets()->registerFor(outer: $outer, filter: self::filter('3')));
	}//end testTheOuterRegisterServesAFilterThatNamesNoOther()

	/**
	 * Without a register mapper a numeric id stands for itself; anything else is refused.
	 *
	 * @return void
	 */
	public function testWithoutAMapperOnlyANumericRegisterIdResolves(): void {
		$found = $this->targets()->registerFor(outer: self::register(3), filter: self::filter('7'));
		$this->assertSame(7, $found->getId());

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("The register 'people' that property 'owner' references cannot be found.");
		$this->targets()->registerFor(outer: self::register(3), filter: self::filter('people'));
	}//end testWithoutAMapperOnlyANumericRegisterIdResolves()

	/**
	 * A register the mapper cannot find is refused, not replaced by the outer one.
	 *
	 * @return void
	 */
	public function testARegisterTheMapperCannotFindIsRefused(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturnCallback(static function ($id): Register {
			if ($id === 'people') {
				return self::register(9);
			}

			throw new RuntimeException('gone');
		});

		$this->assertSame(9, $this->targets(registers: $registers)->registerFor(outer: self::register(3), filter: self::filter('people'))->getId());

		$this->expectException(InvalidArgumentException::class);
		$this->targets(registers: $registers)->registerFor(outer: self::register(3), filter: self::filter('missing'));
	}//end testARegisterTheMapperCannotFindIsRefused()

	/**
	 * A schema resolves by its one slug, else by numeric id.
	 *
	 * @return void
	 */
	public function testASchemaResolvesBySlugThenById(): void {
		$bySlug = self::schema(1);
		$byId   = self::schema(42);
		$targets = $this->targets(bySlug: ['person' => [$bySlug]], byId: [42 => $byId]);

		$this->assertSame($bySlug, $targets->resolveSchema(name: 'person'));
		$this->assertSame($byId, $targets->resolveSchema(name: '42'));
	}//end testASchemaResolvesBySlugThenById()

	/**
	 * Two schemas with one slug make the filter ambiguous, and it is refused.
	 *
	 * @return void
	 */
	public function testAnAmbiguousSlugIsRefused(): void {
		$targets = $this->targets(bySlug: ['person' => [self::schema(1), self::schema(2)]]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("More than one schema is called 'person'");
		$targets->resolveSchema(name: 'person');
	}//end testAnAmbiguousSlugIsRefused()

	/**
	 * A name no schema answers is refused by resolveSchema and null from findSchema.
	 *
	 * @return void
	 */
	public function testAnUnknownSchemaIsRefusedOrNull(): void {
		$uuid    = self::schema(5);
		$targets = $this->targets(byId: ['0b6f-uuid' => $uuid]);

		$this->assertSame($uuid, $targets->findSchema(name: '0b6f-uuid'));
		$this->assertNull($targets->findSchema(name: 'nobody'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("There is no schema called 'nobody'");
		$targets->resolveSchema(name: 'nobody');
	}//end testAnUnknownSchemaIsRefusedOrNull()
}//end class

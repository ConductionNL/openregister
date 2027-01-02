<?php

/**
 * How a related-row filter turns the names it carries into a register and a schema.
 *
 * A wrong answer here filters against the wrong table, so the refusals matter as
 * much as the lookups: an ambiguous slug or an unknown register must throw, not
 * fall back to the first match or to the queried register.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Query\RelatedRowFilter;
use OCA\OpenRegister\Service\Query\RelatedRowLink;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowNames::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaRefInRegister::class)]
class RelatedRowNamesTest extends TestCase {

	/**
	 * A filter without a register of its own stays in the queried register.
	 *
	 * @return void
	 */
	public function testAFilterWithoutARegisterStaysInTheQueriedOne(): void {
		$queried = $this->register(id: 4);

		$this->assertSame($queried, $this->names()->registerFor(queried: $queried, filter: $this->filter(register: null)));
	}//end testAFilterWithoutARegisterStaysInTheQueriedOne()

	/**
	 * A filter naming the queried register by its id is not looked up again.
	 *
	 * @return void
	 */
	public function testAFilterNamingTheQueriedRegisterIsNotLookedUp(): void {
		$queried   = $this->register(id: 4);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->never())->method('find');

		$names = $this->names(registers: $registers);

		$this->assertSame($queried, $names->registerFor(queried: $queried, filter: $this->filter(register: '4')));
	}//end testAFilterNamingTheQueriedRegisterIsNotLookedUp()

	/**
	 * Without a register mapper, a digit id still names a register.
	 *
	 * @return void
	 */
	public function testWithoutAMapperADigitIdNamesARegister(): void {
		$register = $this->names()->registerFor(queried: $this->register(id: 4), filter: $this->filter(register: '9'));

		$this->assertSame(9, $register->getId());
	}//end testWithoutAMapperADigitIdNamesARegister()

	/**
	 * Without a register mapper, a slug cannot be resolved and is refused with the property it came from.
	 *
	 * @return void
	 */
	public function testWithoutAMapperASlugIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("The register 'personen' that property 'aanvrager' references cannot be found.");

		$this->names()->registerFor(queried: $this->register(id: 4), filter: $this->filter(register: 'personen'));
	}//end testWithoutAMapperASlugIsRefused()

	/**
	 * A register the mapper does not know is refused, not replaced by the queried register.
	 *
	 * @return void
	 */
	public function testAnUnknownRegisterIsRefused(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willThrowException(new RuntimeException('not found'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("The register 'personen' that property 'aanvrager' references cannot be found.");

		$this->names(registers: $registers)->registerFor(queried: $this->register(id: 4), filter: $this->filter(register: 'personen'));
	}//end testAnUnknownRegisterIsRefused()

	/**
	 * A register the mapper finds is the one the filter follows into.
	 *
	 * @return void
	 */
	public function testAKnownRegisterIsFollowed(): void {
		$other     = $this->register(id: 12);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($other);

		$this->assertSame($other, $this->names(registers: $registers)->registerFor(queried: $this->register(id: 4), filter: $this->filter(register: 'personen')));
	}//end testAKnownRegisterIsFollowed()

	/**
	 * Two schemas answering one slug make the filter ambiguous, so it is refused instead of taking the first.
	 *
	 * @return void
	 */
	public function testAnAmbiguousSlugIsRefused(): void {
		$names = $this->names(bySlug: [$this->schema(id: 1), $this->schema(id: 2)]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("More than one schema is called 'persoon', so the related-row filter is ambiguous.");

		$names->resolveSchema(name: 'persoon');
	}//end testAnAmbiguousSlugIsRefused()

	/**
	 * A slug one schema answers resolves to that schema.
	 *
	 * @return void
	 */
	public function testAUniqueSlugResolves(): void {
		$schema = $this->schema(id: 1);

		$this->assertSame($schema, $this->names(bySlug: [$schema])->resolveSchema(name: 'persoon'));
	}//end testAUniqueSlugResolves()

	/**
	 * A digit name no slug answers is read as a schema id.
	 *
	 * @return void
	 */
	public function testADigitNameIsReadAsAnId(): void {
		$schema  = $this->schema(id: 7);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findBySlug')->willReturn([]);
		$schemas->expects($this->once())->method('find')->with(7)->willReturn($schema);

		$this->assertSame($schema, $this->namesOver(schemas: $schemas)->resolveSchema(name: '7'));
	}//end testADigitNameIsReadAsAnId()

	/**
	 * A name that is neither a slug nor an existing id is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownSchemaIsRefused(): void {
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findBySlug')->willReturn([]);
		$schemas->method('find')->willThrowException(new RuntimeException('not found'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("There is no schema called '404' to filter related rows on.");

		$this->namesOver(schemas: $schemas)->resolveSchema(name: '404');
	}//end testAnUnknownSchemaIsRefused()

	/**
	 * The names helper over a schema mapper that answers one slug lookup.
	 *
	 * @param array<int, Schema>           $bySlug    What the slug lookup answers.
	 * @param RegisterMapperInterface|null $registers The register mapper, or none.
	 *
	 * @return RelatedRowNames The helper.
	 */
	private function names(array $bySlug=[], ?RegisterMapperInterface $registers=null): RelatedRowNames {
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findBySlug')->willReturn($bySlug);

		return $this->namesOver(schemas: $schemas, registers: $registers);
	}//end names()

	/**
	 * The names helper over the given mappers.
	 *
	 * @param SchemaMapper                 $schemas   The schema mapper.
	 * @param RegisterMapperInterface|null $registers The register mapper, or none.
	 *
	 * @return RelatedRowNames The helper.
	 */
	private function namesOver(SchemaMapper $schemas, ?RegisterMapperInterface $registers=null): RelatedRowNames {
		return new RelatedRowNames(
			lookups: new RelatedRowLookups(schemaMapper: $schemas, tableHandler: $this->createMock(MagicTableHandler::class), registerMapper: $registers),
			logger: new NullLogger()
		);
	}//end namesOver()

	/**
	 * A forward filter over property `aanvrager`, optionally naming a register.
	 *
	 * @param string|null $register The register the filter names, or null.
	 *
	 * @return RelatedRowFilter The filter.
	 */
	private function filter(?string $register): RelatedRowFilter {
		return new RelatedRowFilter(schema: 'persoon', foreignKey: 'aanvrager', conditions: [], link: new RelatedRowLink(register: $register));
	}//end filter()

	/**
	 * A register with an id.
	 *
	 * @param int $id The id.
	 *
	 * @return Register The register.
	 */
	private function register(int $id): Register {
		$register = new Register();
		$register->setId($id);

		return $register;
	}//end register()

	/**
	 * A schema with an id.
	 *
	 * @param int $id The id.
	 *
	 * @return Schema The schema.
	 */
	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);

		return $schema;
	}//end schema()
}//end class

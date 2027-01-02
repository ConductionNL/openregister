<?php

/**
 * The listing names each trail through the register and schema mappers of the catalog it is given.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SearchTrail;
use OCA\OpenRegister\Db\SearchTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\SearchTrailListing;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\SearchTrailListing::class)]
#[UsesClass(\OCA\OpenRegister\Service\SearchTrailNameEnricher::class)]
#[UsesClass(\OCA\OpenRegister\Service\SearchTrailQueryConfig::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SearchTrail::class)]
class SearchTrailListingTest extends TestCase {

	/**
	 * The trail rows.
	 *
	 * @var SearchTrailMapperInterface&MockObject
	 */
	private SearchTrailMapperInterface&MockObject $trails;

	/**
	 * Build the trail mapper.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->trails = $this->createMock(type: SearchTrailMapperInterface::class);
	}//end setUp()

	/**
	 * A page names its trails from the catalog's register and schema mappers, and counts its pages.
	 *
	 * @return void
	 */
	public function testAPageNamesItsTrailsFromTheCatalogAndCountsThePages(): void {
		$this->trails->method('findAll')->willReturn([$this->trail()]);
		$this->trails->method('count')->willReturn(5);

		$page = $this->listing()->page(config: ['limit' => 2]);

		self::assertSame(expected: 'Klanten', actual: $page['results'][0]->getRegisterName());
		self::assertSame(expected: 'Klant', actual: $page['results'][0]->getSchemaName());
		self::assertSame(expected: 5, actual: $page['total']);
		self::assertSame(expected: 3, actual: $page['pages']);
		self::assertSame(expected: 2, actual: $page['limit']);
	}//end testAPageNamesItsTrailsFromTheCatalogAndCountsThePages()

	/**
	 * One trail is read by its id and named from the catalog.
	 *
	 * @return void
	 */
	public function testOneTrailIsNamedFromTheCatalog(): void {
		$this->trails->expects(self::once())->method('find')->with(42)->willReturn($this->trail());

		$trail = $this->listing()->one(id: 42);

		self::assertSame(expected: 'Klanten', actual: $trail->getRegisterName());
		self::assertSame(expected: 'Klant', actual: $trail->getSchemaName());
	}//end testOneTrailIsNamedFromTheCatalog()

	/**
	 * The listing over a catalog whose register 5 is "Klanten" and schema 9 is "Klant".
	 *
	 * @return SearchTrailListing
	 */
	private function listing(): SearchTrailListing {
		$register = new Register();
		$register->setTitle('Klanten');
		$schema = new Schema();
		$schema->setTitle('Klant');

		$registers = $this->createMock(type: RegisterMapperInterface::class);
		$registers->method('find')->with(5)->willReturn($register);
		$schemas = $this->createMock(type: SchemaMapperInterface::class);
		$schemas->method('find')->with(9)->willReturn($schema);

		$catalog = $this->createMock(type: RegisterSchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($registers);
		$catalog->method('schemas')->willReturn($schemas);

		return new SearchTrailListing(searchTrailMapper: $this->trails, catalog: $catalog);
	}//end listing()

	/**
	 * A trail in register 5 and schema 9.
	 *
	 * @return SearchTrail
	 */
	private function trail(): SearchTrail {
		$trail = new SearchTrail();
		$trail->setRegister(5);
		$trail->setSchema(9);

		return $trail;
	}//end trail()
}//end class

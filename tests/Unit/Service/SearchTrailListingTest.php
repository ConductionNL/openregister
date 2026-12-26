<?php

/**
 * Tests for SearchTrailListing, the paged and single reads of the search trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SearchTrail;
use OCA\OpenRegister\Db\SearchTrailCriteria;
use OCA\OpenRegister\Db\SearchTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\SearchTrailListing;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A page carries the trails with register and schema names, the total and the paging numbers.
 */
final class SearchTrailListingTest extends TestCase {

	/**
	 * The search trail mapper.
	 *
	 * @var SearchTrailMapperInterface&MockObject
	 */
	private SearchTrailMapperInterface&MockObject $trails;

	/**
	 * The listing under test.
	 *
	 * @var SearchTrailListing
	 */
	private SearchTrailListing $listing;

	/**
	 * A listing whose register lookup fails and whose schema lookup finds "Persons".
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->trails = $this->createMock(originalClassName: SearchTrailMapperInterface::class);

		$registers = $this->createMock(originalClassName: RegisterMapperInterface::class);
		$registers->method('find')->willThrowException(exception: new Exception(message: 'gone'));

		$schema = new Schema();
		$schema->setTitle('Persons');
		$schemas = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(value: $schema);

		$this->listing = new SearchTrailListing(searchTrailMapper: $this->trails, registerMapper: $registers, schemaMapper: $schemas);
	}//end setUp()

	/**
	 * A trail of register 3 and schema 9.
	 *
	 * @return SearchTrail The trail.
	 */
	private function trail(): SearchTrail {
		$trail = new SearchTrail();
		$trail->setRegister(3);
		$trail->setSchema(9);

		return $trail;
	}//end trail()

	/**
	 * Page 2 of 20 asks for offset 20, and 45 rows make three pages; names are filled in.
	 *
	 * @return void
	 */
	public function testPageCarriesNamesTotalAndPaging(): void {
		$this->trails->expects($this->once())->method('findAll')->willReturnCallback(
			function (ListQuery $query, SearchTrailCriteria $criteria): array {
				self::assertSame(expected: 20, actual: $query->limit);
				self::assertSame(expected: 20, actual: $query->offset);
				self::assertSame(expected: 'permit', actual: $criteria->search);
				return [$this->trail()];
			}
		);
		$this->trails->method('count')->willReturn(value: 45);

		$page = $this->listing->page(config: ['page' => 2, 'limit' => 20, 'search' => 'permit']);

		self::assertSame(expected: 45, actual: $page['total']);
		self::assertSame(expected: 3, actual: $page['pages']);
		self::assertSame(expected: 2, actual: $page['page']);
		self::assertSame(expected: 20, actual: $page['limit']);
		self::assertSame(expected: 20, actual: $page['offset']);
		self::assertSame(expected: 'Register 3', actual: $page['results'][0]->getRegisterName());
		self::assertSame(expected: 'Persons', actual: $page['results'][0]->getSchemaName());
	}//end testPageCarriesNamesTotalAndPaging()

	/**
	 * An empty trail gives zero pages.
	 *
	 * @return void
	 */
	public function testEmptyTrailHasNoPages(): void {
		$this->trails->method('findAll')->willReturn(value: []);
		$this->trails->method('count')->willReturn(value: 0);

		$page = $this->listing->page(config: []);

		self::assertSame(expected: [], actual: $page['results']);
		self::assertSame(expected: 0, actual: $page['pages']);
		self::assertSame(expected: 1, actual: $page['page']);
	}//end testEmptyTrailHasNoPages()

	/**
	 * One trail is read by id and gets its names.
	 *
	 * @return void
	 */
	public function testOneIsEnriched(): void {
		$this->trails->expects($this->once())->method('find')->with(12)->willReturn(value: $this->trail());

		$trail = $this->listing->one(id: 12);

		self::assertSame(expected: 'Register 3', actual: $trail->getRegisterName());
		self::assertSame(expected: 'Persons', actual: $trail->getSchemaName());
	}//end testOneIsEnriched()
}//end class

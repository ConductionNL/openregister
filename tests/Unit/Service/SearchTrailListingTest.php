<?php

/**
 * SearchTrailListing: one page of search trails with its paging, and one trail, both carrying register and schema names.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SearchTrail;
use OCA\OpenRegister\Db\SearchTrailCriteria;
use OCA\OpenRegister\Db\SearchTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\SearchTrailListing;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
 */
class SearchTrailListingTest extends TestCase {

	/**
	 * The trail rows.
	 *
	 * @var SearchTrailMapperInterface&MockObject
	 */
	private SearchTrailMapperInterface&MockObject $trails;

	/**
	 * Names the registers.
	 *
	 * @var RegisterMapperInterface&MockObject
	 */
	private RegisterMapperInterface&MockObject $registers;

	/**
	 * Names the schemas.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface&MockObject $schemas;

	/**
	 * The list query findAll() was called with.
	 *
	 * @var ListQuery|null
	 */
	private ?ListQuery $listQuery = null;

	/**
	 * The criteria findAll() and count() were called with, in call order.
	 *
	 * @var SearchTrailCriteria[]
	 */
	private array $criteria = [];

	protected function setUp(): void {
		$this->trails = $this->createMock(SearchTrailMapperInterface::class);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
	}

	private function listing(): SearchTrailListing {
		return new SearchTrailListing(
			searchTrailMapper: $this->trails,
			registerMapper: $this->registers,
			schemaMapper: $this->schemas
		);
	}

	private function trail(?int $register, ?int $schema): SearchTrail {
		$trail = new SearchTrail();
		$trail->setRegister($register);
		$trail->setSchema($schema);
		return $trail;
	}

	/**
	 * @param SearchTrail[] $rows  The rows findAll() returns.
	 * @param int           $total The count count() returns.
	 *
	 * @return void
	 */
	private function rowsAndTotal(array $rows, int $total): void {
		$this->trails->method('findAll')->willReturnCallback(
			function (ListQuery $query, ?SearchTrailCriteria $criteria = null) use ($rows): array {
				$this->listQuery = $query;
				$this->criteria[] = $criteria;
				return $rows;
			}
		);
		$this->trails->method('count')->willReturnCallback(
			function (?SearchTrailCriteria $criteria = null) use ($total): int {
				$this->criteria[] = $criteria;
				return $total;
			}
		);
	}

	private function titled(string $class, string $title): Register|Schema {
		$entity = new $class();
		$entity->setTitle($title);
		return $entity;
	}

	public function testAPageCarriesItsRowsTotalAndPaging(): void {
		$this->rowsAndTotal(rows: [$this->trail(null, null)], total: 45);

		$page = $this->listing()->page(['limit' => 10, 'page' => 3]);

		$this->assertCount(1, $page['results']);
		$this->assertSame(45, $page['total']);
		$this->assertSame(3, $page['page']);
		$this->assertSame(5, $page['pages']);
		$this->assertSame(10, $page['limit']);
		$this->assertSame(20, $page['offset']);
	}

	public function testThePageAsksTheMapperForTheProcessedLimitOffsetAndSort(): void {
		$this->rowsAndTotal(rows: [], total: 0);

		$this->listing()->page(['limit' => 5, 'offset' => 15, 'sort' => 'searchTerm', 'order' => 'ASC']);

		$this->assertSame(5, $this->listQuery->limit);
		$this->assertSame(15, $this->listQuery->offset);
		$this->assertSame(['searchTerm' => 'ASC'], $this->listQuery->sort);
	}

	public function testRowsAndTotalAreFilteredByTheSameCriteria(): void {
		$this->rowsAndTotal(rows: [], total: 0);

		$this->listing()->page(['user' => 'alice', 'search' => 'tax', 'from' => '2026-01-01', 'to' => '2026-02-01']);

		$this->assertCount(2, $this->criteria);
		foreach ($this->criteria as $criteria) {
			$this->assertSame(['user' => 'alice'], $criteria->filters);
			$this->assertSame('tax', $criteria->search);
			$this->assertSame('2026-01-01', $criteria->from->format('Y-m-d'));
			$this->assertSame('2026-02-01', $criteria->to->format('Y-m-d'));
		}
	}

	public function testPagesRoundUpAPartialLastPage(): void {
		$this->rowsAndTotal(rows: [], total: 41);

		$this->assertSame(3, $this->listing()->page(['limit' => 20])['pages']);
	}

	public function testAnEmptyResultHasNoPages(): void {
		$this->rowsAndTotal(rows: [], total: 0);

		$page = $this->listing()->page([]);

		$this->assertSame(0, $page['pages']);
		$this->assertSame(20, $page['limit']);
		$this->assertSame(0, $page['offset']);
		$this->assertSame(1, $page['page']);
	}

	public function testPageRowsCarryTheirRegisterAndSchemaNames(): void {
		$this->rowsAndTotal(rows: [$this->trail(7, 9)], total: 1);
		$this->registers->method('find')->willReturn($this->titled(Register::class, 'Permits'));
		$this->schemas->method('find')->willReturn($this->titled(Schema::class, 'Application'));

		$trail = $this->listing()->page([])['results'][0];

		$this->assertSame('Permits', $trail->getRegisterName());
		$this->assertSame('Application', $trail->getSchemaName());
	}

	public function testOneReadsTheTrailByIdAndNamesItsRegisterAndSchema(): void {
		$stored = $this->trail(4, 2);
		$this->trails->expects($this->once())->method('find')->with(12)->willReturn($stored);
		$this->registers->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->schemas->method('find')->willReturn($this->titled(Schema::class, 'Case'));

		$trail = $this->listing()->one(12);

		$this->assertSame($stored, $trail);
		$this->assertSame('Register 4', $trail->getRegisterName());
		$this->assertSame('Case', $trail->getSchemaName());
	}
}

<?php

/**
 * CountsThroughFindAll counts every match of a query, not the page the query
 * asks for: a figure that asks for one row of a virtual register (such as the
 * acting user's tasks) must count all its rows.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectSource\CountsThroughFindAll;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\CountsThroughFindAll::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\SourcedTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class CountsThroughFindAllTest extends TestCase {

	/**
	 * A provider over seven rows that pages like a real one and remembers the query it was read with.
	 *
	 * @return object The provider.
	 */
	private function provider(): object {
		return new class {
			use CountsThroughFindAll;

			/**
			 * @var array<string, mixed>|null The query of the last read.
			 */
			public ?array $lastQuery = null;

			/**
			 * Seven rows, windowed by limit and offset.
			 *
			 * @param SourcedTable         $source The source.
			 * @param array<string, mixed> $query  The query.
			 *
			 * @return array<int, int> The rows of the page.
			 */
			public function findAll(SourcedTable $source, array $query = []): array {
				$this->lastQuery = $query;
				$rows = array_slice(range(1, 7), (int) ($query['offset'] ?? 0));

				return isset($query['limit']) === true ? array_slice($rows, 0, (int) $query['limit']) : $rows;
			}
		};
	}

	/**
	 * The sourced table the reads name.
	 *
	 * @return SourcedTable The table.
	 */
	private function source(): SourcedTable {
		return new SourcedTable(table: new RegisterSchema(register: new Register(), schema: new Schema()), config: []);
	}

	/**
	 * A one-row request counts all seven rows, and keeps its filters.
	 *
	 * @return void
	 */
	public function testCountIgnoresThePageWindow(): void {
		$provider = $this->provider();

		$this->assertSame(7, $provider->count($this->source(), ['limit' => 1, 'offset' => 3, 'filters' => ['status' => 'in-process']]));
		$this->assertSame(['filters' => ['status' => 'in-process']], $provider->lastQuery);
	}

	/**
	 * Without a window the count is the number of rows.
	 *
	 * @return void
	 */
	public function testCountWithoutWindow(): void {
		$this->assertSame(7, $this->provider()->count($this->source(), []));
	}
}

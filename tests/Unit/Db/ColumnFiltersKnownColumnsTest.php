<?php

/**
 * A list read's column filters keep only the entity's columns.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ColumnFiltersTrait;
use OCA\OpenRegister\Db\Source;
use PHPUnit\Framework\TestCase;

/**
 * `GET /api/configurations?limit=10` answered 500: every query parameter became
 * a condition, and `limit` is no column.
 */
class ColumnFiltersKnownColumnsTest extends TestCase {

	/**
	 * Call the trait's filter on a mapper of sources.
	 *
	 * @param array $filters The filters.
	 *
	 * @return array The known filters.
	 */
	private static function known(array $filters): array {
		$mapper = new class {
			use ColumnFiltersTrait;

			/**
			 * The entity class, as QBMapper names it.
			 *
			 * @var string
			 */
			protected string $entityClass = Source::class;

			/**
			 * Expose the private filter.
			 *
			 * @param array $filters The filters.
			 *
			 * @return array The known filters.
			 */
			public function run(array $filters): array {
				return $this->knownColumnFilters(filters: $filters);
			}
		};

		return $mapper->run($filters);
	}

	/**
	 * Paging and unknown parameters are dropped.
	 *
	 * @return void
	 */
	public function testPagingAndUnknownParametersAreDropped(): void {
		$this->assertSame([], self::known(['limit' => '10', '_limit' => '10', 'foo' => 'x', 0 => 'y', '' => 'z']));
	}

	/**
	 * A column keeps its name and value.
	 *
	 * @return void
	 */
	public function testAColumnIsKept(): void {
		$this->assertSame(['title' => 'Harvest', 'type' => 'IS NULL'], self::known(['title' => 'Harvest', 'type' => 'IS NULL']));
	}

	/**
	 * A property name is turned into its column.
	 *
	 * @return void
	 */
	public function testAPropertyNameBecomesItsColumn(): void {
		$this->assertSame(['database_url' => 'x', 'sync_enabled' => '1'], self::known(['databaseUrl' => 'x', 'sync_enabled' => '1']));
	}
}

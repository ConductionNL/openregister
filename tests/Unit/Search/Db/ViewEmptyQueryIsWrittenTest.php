<?php

/**
 * An empty view query still goes into the insert.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Db
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Db;

use OCA\OpenRegister\Search\Db\View;
use PHPUnit\Framework\TestCase;

/**
 * The query column is NOT NULL without a default: `POST /api/views` with
 * `"query": {}` answered 500 because the empty query was never written.
 */
class ViewEmptyQueryIsWrittenTest extends TestCase {
	/**
	 * An empty query is part of the insert.
	 *
	 * @return void
	 */
	public function testAnEmptyQueryIsMarkedWritten(): void {
		$view = new View();
		$view->setQuery([]);

		$this->assertArrayHasKey('query', $view->getUpdatedFields());
		$this->assertSame([], $view->getQuery());
	}

	/**
	 * A null query is kept as null and still marked written.
	 *
	 * @return void
	 */
	public function testANullQueryIsMarkedWritten(): void {
		$view = new View();
		$view->setQuery(null);

		$this->assertNull($view->getQuery());
		$this->assertArrayHasKey('query', $view->getUpdatedFields());
	}

	/**
	 * A filled query keeps its value.
	 *
	 * @return void
	 */
	public function testAQueryKeepsItsValue(): void {
		$view = new View();
		$view->setQuery(['registers' => [1]]);

		$this->assertSame(['registers' => [1]], $view->getQuery());
	}
}

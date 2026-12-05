<?php

/**
 * Tests for MarkerSourceFallback: the unlinked rows a provider finds by the legacy marker.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Service\Integration\Providers\MarkerScan;
use OCA\OpenRegister\Service\Integration\Providers\MarkerSourceFallback;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * A provider using the trait, with the scan replaced by a recorder.
 */
final class MarkerSourceFallbackHost {
	use MarkerSourceFallback;

	private const MARKER_PREFIX = '[or:';

	private const MARKER_SOURCE = [
		'table' => 'collectives_pages',
		'column' => 'slug',
		'extra' => ['emoji', 'last_user_id'],
		'id' => 'id',
		'url' => '/index.php/apps/collectives/',
	];

	/**
	 * The scan the trait asked for.
	 *
	 * @var MarkerScan|null
	 */
	public ?MarkerScan $scan = null;

	/**
	 * The connection handed to the scan.
	 *
	 * @var IDBConnection|null
	 */
	public ?IDBConnection $seenDb = null;

	/**
	 * Build the host.
	 *
	 * @param IDBConnection $db   The connection.
	 * @param array         $rows The rows the scan answers.
	 */
	public function __construct(
		private IDBConnection $db,
		private array $rows,
	) {
	}//end __construct()

	/**
	 * Record the scan and answer the fixed rows.
	 *
	 * @param IDBConnection $db   The connection.
	 * @param MarkerScan    $scan The scan.
	 *
	 * @return array
	 */
	protected function scanMarker(IDBConnection $db, MarkerScan $scan): array {
		$this->seenDb = $db;
		$this->scan = $scan;
		return $this->rows;
	}//end scanMarker()

	/**
	 * Expose the trait's read.
	 *
	 * @param string $objectId The object uuid.
	 *
	 * @return array
	 */
	public function rowsFor(string $objectId): array {
		return $this->unlinkedRows(objectId: $objectId);
	}//end rowsFor()

	/**
	 * Expose the trait's row shape.
	 *
	 * @param array $row The raw row.
	 *
	 * @return array
	 */
	public function shape(array $row): array {
		return $this->rowFromMarker(row: $row);
	}//end shape()
}//end class

/**
 * The scan is built from the provider's marker source, and every row becomes id, title, url and data.
 */
class MarkerSourceFallbackTest extends TestCase {
	/**
	 * The scan looks in the source's table and column for the closed marker, id column first.
	 *
	 * @return void
	 */
	public function testTheScanUsesTheMarkerSourceAndTheClosedMarker(): void {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$host = new MarkerSourceFallbackHost(db: $db, rows: []);

		$this->assertSame(expected: [], actual: $host->rowsFor(objectId: 'abc-123'));

		$this->assertSame(expected: $db, actual: $host->seenDb);
		$this->assertSame(expected: 'collectives_pages', actual: $host->scan->table);
		$this->assertSame(expected: 'slug', actual: $host->scan->markerColumn);
		$this->assertSame(expected: '[or:abc-123]', actual: $host->scan->marker);
		$this->assertSame(expected: ['id', 'emoji', 'last_user_id'], actual: $host->scan->columns);
	}//end testTheScanUsesTheMarkerSourceAndTheClosedMarker()

	/**
	 * Each scanned row becomes a linked row: string id, the marker column as title, the app url and the raw row.
	 *
	 * @return void
	 */
	public function testEveryRowBecomesALinkedRow(): void {
		$raw = ['id' => 42, 'slug' => 'Vergadering [or:abc-123]', 'emoji' => null, 'last_user_id' => 'sanne'];
		$host = new MarkerSourceFallbackHost(db: $this->createMock(originalClassName: IDBConnection::class), rows: [$raw]);

		$rows = $host->rowsFor(objectId: 'abc-123');

		$this->assertSame(
			expected: [['id' => '42', 'title' => 'Vergadering [or:abc-123]', 'url' => '/index.php/apps/collectives/42', 'data' => $raw]],
			actual: $rows
		);
	}//end testEveryRowBecomesALinkedRow()

	/**
	 * A row without id or title column still gives strings, never a null.
	 *
	 * @return void
	 */
	public function testAMissingIdOrTitleBecomesAnEmptyString(): void {
		$host = new MarkerSourceFallbackHost(db: $this->createMock(originalClassName: IDBConnection::class), rows: []);

		$row = $host->shape(row: ['emoji' => 'x']);

		$this->assertSame(expected: '', actual: $row['id']);
		$this->assertSame(expected: '', actual: $row['title']);
		$this->assertSame(expected: '/index.php/apps/collectives/', actual: $row['url']);
		$this->assertSame(expected: ['emoji' => 'x'], actual: $row['data']);
	}//end testAMissingIdOrTitleBecomesAnEmptyString()

	/**
	 * The select list puts the id column first, then the marker column, then the extras, without repeats.
	 *
	 * @return void
	 */
	public function testTheSelectListIsIdMarkerThenExtrasWithoutRepeats(): void {
		$scan = new MarkerScan(table: 't', markerColumn: 'slug', marker: '[or:x]', columns: ['id', 'slug', 'emoji']);

		$this->assertSame(expected: ['id', 'slug', 'emoji'], actual: $scan->selectList());
		$this->assertSame(expected: ['id', 'm'], actual: (new MarkerScan(table: 't', markerColumn: 'm', marker: 'x', columns: []))->selectList());
	}//end testTheSelectListIsIdMarkerThenExtrasWithoutRepeats()
}//end class

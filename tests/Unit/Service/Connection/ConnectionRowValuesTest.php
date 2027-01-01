<?php

/**
 * ConnectionRowValues unit tests.
 *
 * A synchronization's and a connection's name with their fallbacks, a row's id
 * and a run's time.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Connection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Connection;

use OCA\OpenRegister\Service\Connection\ConnectionRowValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The values the connection health report reads from its rows.
 */
#[CoversClass(\OCA\OpenRegister\Service\Connection\ConnectionRowValues::class)]
final class ConnectionRowValuesTest extends TestCase {

	/**
	 * A synchronization's name wins; without one its id is used.
	 *
	 * @return void
	 */
	public function testSynchronizationNameFallsBackToTheId(): void {
		$values = new ConnectionRowValues();
		$names  = ['s1' => ['name' => 'Pull persons', 'source' => 'BRP'], 's2' => ['name' => '', 'source' => '']];

		$this->assertSame('Pull persons', $values->synchronizationName(syncId: 's1', names: $names));
		$this->assertSame('s2', $values->synchronizationName(syncId: 's2', names: $names));
		$this->assertSame('s3', $values->synchronizationName(syncId: 's3', names: $names));
	}//end testSynchronizationNameFallsBackToTheId()

	/**
	 * A connection's trimmed title wins; without one its key is used.
	 *
	 * @return void
	 */
	public function testConnectionNameFallsBackToTheKey(): void {
		$values = new ConnectionRowValues();

		$this->assertSame('Mail', $values->connectionName(connection: ['title' => '  Mail ', 'key' => 'mail']));
		$this->assertSame('mail', $values->connectionName(connection: ['title' => '   ', 'key' => 'mail']));
		$this->assertSame('', $values->connectionName(connection: []));
	}//end testConnectionNameFallsBackToTheKey()

	/**
	 * A row's id is `id`, else `@self.id`, else `uuid`.
	 *
	 * @return void
	 */
	public function testIdOfReadsIdThenSelfThenUuid(): void {
		$values = new ConnectionRowValues();

		$this->assertSame('a', $values->idOf(row: ['id' => 'a', '@self' => ['id' => 'b'], 'uuid' => 'c']));
		$this->assertSame('b', $values->idOf(row: ['@self' => ['id' => 'b'], 'uuid' => 'c']));
		$this->assertSame('c', $values->idOf(row: ['uuid' => 'c']));
		$this->assertSame('', $values->idOf(row: []));
	}//end testIdOfReadsIdThenSelfThenUuid()

	/**
	 * A time is Unix time; empty and unreadable values are null.
	 *
	 * @return void
	 */
	public function testTimeReadsATimestampOrNull(): void {
		$values = new ConnectionRowValues();

		$this->assertSame(1794553200, $values->time(value: '2026-11-13T07:00:00+00:00'));
		$this->assertNull($values->time(value: ''));
		$this->assertNull($values->time(value: null));
		$this->assertNull($values->time(value: 'not a time'));
	}//end testTimeReadsATimestampOrNull()
}//end class

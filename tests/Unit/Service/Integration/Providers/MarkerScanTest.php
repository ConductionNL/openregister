<?php

/**
 * The select list of a marker scan.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Service\Integration\Providers\MarkerScan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MarkerScan::class)]
class MarkerScanTest extends TestCase {

	public function testTheSelectListLeadsWithThePrimaryKeyThenTheMarkerColumn(): void {
		$scan = new MarkerScan(table: 'notes', markerColumn: 'body', marker: '[or:abc]', columns: ['note_id', 'title']);

		$this->assertSame(['note_id', 'body', 'title'], $scan->selectList());
	}

	public function testAColumnNamedTwiceIsSelectedOnce(): void {
		$scan = new MarkerScan(table: 'notes', markerColumn: 'body', marker: '[or:abc]', columns: ['id', 'body', 'title', 'title']);

		$this->assertSame(['id', 'body', 'title'], $scan->selectList());
	}

	public function testWithoutColumnsThePrimaryKeyDefaultsToId(): void {
		$scan = new MarkerScan(table: 'notes', markerColumn: 'body', marker: '[or:abc]');

		$this->assertSame(['id', 'body'], $scan->selectList());
	}

	public function testAnEmptyColumnListFallsBackToIdAndTheMarkerColumn(): void {
		$scan = new MarkerScan(table: 'notes', markerColumn: 'description', marker: '[or:abc]', columns: []);

		$this->assertSame(['id', 'description'], $scan->selectList());
	}
}

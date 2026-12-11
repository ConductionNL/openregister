<?php

/**
 * Unit tests for the version GgmSnapshot reports for its loaded source.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\GgmSnapshot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GgmSnapshot::class)]
final class GgmSnapshotVersionTest extends TestCase {

	public function testASourceWithABlankVersionReportsTheConfiguredOne(): void {
		$snapshot = new GgmSnapshot('', 'bundled-v', ['version' => '', 'objecttypen' => []]);

		$this->assertSame('bundled-v', $snapshot->version());
	}//end testASourceWithABlankVersionReportsTheConfiguredOne()

	public function testASourceVersionWinsOverTheConfiguredOne(): void {
		$snapshot = new GgmSnapshot('', 'bundled-v', ['version' => '2.1', 'objecttypen' => []]);

		$this->assertSame('2.1', $snapshot->version());
	}//end testASourceVersionWinsOverTheConfiguredOne()
}//end class

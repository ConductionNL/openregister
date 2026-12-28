<?php

/**
 * HarvestedWrite: the payload a harvest writes and the local object it overwrites.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Sync\HarvestedWrite;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Sync\HarvestedWrite
 */
class HarvestedWriteTest extends TestCase {

	public function testAWriteWithoutALocalObjectCreatesOne(): void {
		$write = new HarvestedWrite(payload: ['title' => 'Permit 12'], local: null);

		self::assertSame(['title' => 'Permit 12'], $write->payload);
		self::assertNull($write->local);
	}

	public function testAWriteOverALocalObjectKeepsThatSameObject(): void {
		$local = new ObjectEntity();
		$local->setUuid('5b1f0c2e-3d4a-4b6c-8e9f-0a1b2c3d4e5f');

		$write = new HarvestedWrite(payload: ['title' => 'Permit 12, merged'], local: $local);

		self::assertSame($local, $write->local);
		self::assertSame('5b1f0c2e-3d4a-4b6c-8e9f-0a1b2c3d4e5f', $write->local->getUuid());
		self::assertSame(['title' => 'Permit 12, merged'], $write->payload);
	}

	public function testTheWriteCannotBeChangedAfterItIsDecided(): void {
		$write = new HarvestedWrite(payload: ['title' => 'Permit 12'], local: null);

		$this->expectException(Error::class);
		$write->payload = [];
	}
}

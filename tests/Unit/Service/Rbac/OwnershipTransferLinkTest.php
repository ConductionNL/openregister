<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\OwnershipLog;
use OCA\OpenRegister\Service\Rbac\OwnershipTransferLink;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins the link the cascader and the bulk reassigner share: the ownership
 * log and the one transfer step, the closure called as given.
 */
final class OwnershipTransferLinkTest extends TestCase {

	public function testItCarriesTheLogAndCallsTheTransferAsGiven(): void {
		$log   = new OwnershipLog(logger: $this->createMock(LoggerInterface::class));
		$calls = [];
		$link  = new OwnershipTransferLink(
			log: $log,
			transfer: static function (string $record, string $to) use (&$calls): array {
				$calls[] = [$record, $to];
				return ['record' => $record, 'owner' => $to];
			},
		);

		$this->assertSame($log, $link->log);
		$this->assertSame(['record' => 'r-1', 'owner' => 'bob'], ($link->transfer)('r-1', 'bob'));
		$this->assertSame([['r-1', 'bob']], $calls);
	}
}

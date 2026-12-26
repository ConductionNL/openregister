<?php

/**
 * UrnMoveTrail: where a record that moved away from an address lives now.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Urn
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the URN move trail.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Urn;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditHistoryInterface;
use OCA\OpenRegister\Service\Urn\UrnMoveTrail;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The audit trail's move entries, newest first, decide the current address.
 */
class UrnMoveTrailTest extends TestCase {

	private AuditHistoryInterface&MockObject $history;

	private LoggerInterface&MockObject $logger;

	private UrnMoveTrail $trail;

	protected function setUp(): void {
		$this->history = $this->createMock(AuditHistoryInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->trail   = new UrnMoveTrail(trail: $this->history, logger: $this->logger);
	}

	private function move(mixed $from, mixed $to): AuditTrail {
		$entry = $this->createMock(AuditTrail::class);
		$entry->method('getChanged')->willReturn(['from' => $from, 'to' => $to]);
		return $entry;
	}

	public function testItAsksForTheRecordsMovesOnly(): void {
		$this->history->expects($this->once())->method('findObjectActions')
			->with('u-1', $this->callback(static fn (ActionLookupOptions $o): bool => $o->actions === ['moved'] && $o->limit === 50))
			->willReturn([]);

		$this->assertNull($this->trail->movedTo('u-1', ['register' => '1', 'schema' => '2']));
	}

	public function testARecordThatLeftTheAddressIsFoundAtItsNewestTarget(): void {
		$this->history->method('findObjectActions')->willReturn(
			[
				$this->move(['register' => 3, 'schema' => 4], ['register' => 5, 'schema' => 6]),
				$this->move(['register' => 1, 'schema' => 2], ['register' => 3, 'schema' => 4]),
			]
		);

		$this->assertSame(['register' => '5', 'schema' => '6'], $this->trail->movedTo('u-1', ['register' => '1', 'schema' => '2']));
	}

	public function testARecordThatNeverLeftTheAddressIsNotRedirected(): void {
		$this->history->method('findObjectActions')->willReturn(
			[$this->move(['register' => 1, 'schema' => 9], ['register' => 5, 'schema' => 6])]
		);

		$this->assertNull($this->trail->movedTo('u-1', ['register' => '1', 'schema' => '2']));
		$this->assertNull($this->trail->movedTo('u-1', ['register' => '7', 'schema' => '9']));
	}

	public function testAnEntryWithoutAFromAddressDoesNotMatch(): void {
		$this->history->method('findObjectActions')->willReturn([$this->move(null, ['register' => 5, 'schema' => 6])]);

		$this->assertNull($this->trail->movedTo('u-1', ['register' => '', 'schema' => '']));
	}

	public function testANewestEntryWithoutATargetGivesNoAddress(): void {
		$this->history->method('findObjectActions')->willReturn([$this->move(['register' => 1, 'schema' => 2], 'gone')]);

		$this->assertNull($this->trail->movedTo('u-1', ['register' => '1', 'schema' => '2']));
	}

	public function testATargetWithoutFieldsGivesEmptyStrings(): void {
		$this->history->method('findObjectActions')->willReturn([$this->move(['register' => 1, 'schema' => 2], [])]);

		$this->assertSame(['register' => '', 'schema' => ''], $this->trail->movedTo('u-1', ['register' => '1', 'schema' => '2']));
	}

	public function testAFailingTrailIsLoggedAndGivesNoAddress(): void {
		$this->history->method('findObjectActions')->willThrowException(new RuntimeException('no table'));
		$this->logger->expects($this->once())->method('debug')->with('[UrnService] moved lookup failed for "u-1": no table');

		$this->assertNull($this->trail->movedTo('u-1', ['register' => '1', 'schema' => '2']));
	}
}

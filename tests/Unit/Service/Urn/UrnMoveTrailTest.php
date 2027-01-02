<?php

/**
 * UrnMoveTrail: where a record that moved away from an address lives now.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Urn
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Urn;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditHistoryInterface;
use OCA\OpenRegister\Service\Object\MoveObject;
use OCA\OpenRegister\Service\Urn\UrnMoveTrail;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/urn-resource-addressing/spec.md#requirement-a-record-keeps-its-urn-when-it-moves-to-another-register-or-schema
 */
class UrnMoveTrailTest extends TestCase {

	private const FROM = ['register' => 'old-reg', 'schema' => 'old-schema'];

	private function move(?array $from, ?array $to): AuditTrail {
		$entry = new AuditTrail();
		$entry->setChanged(['from' => $from, 'to' => $to]);
		return $entry;
	}

	private function trail(array $entries, ?LoggerInterface $logger = null, ?callable $check = null): UrnMoveTrail {
		$history = $this->createMock(AuditHistoryInterface::class);
		$history->method('findObjectActions')->willReturnCallback(
			static function (string $objectUuid, ActionLookupOptions $options) use ($entries, $check): array {
				if ($check !== null) {
					$check($objectUuid, $options);
				}
				return $entries;
			}
		);
		return new UrnMoveTrail(trail: $history, logger: ($logger ?? $this->createMock(LoggerInterface::class)));
	}

	public function testReturnsTheNewestTargetWhenTheRecordMovedFromTheAddress(): void {
		$seen = [];
		$trail = $this->trail(
			entries: [
				$this->move(from: ['register' => 'mid-reg', 'schema' => 'mid-schema'], to: ['register' => 'new-reg', 'schema' => 'new-schema']),
				$this->move(from: self::FROM, to: ['register' => 'mid-reg', 'schema' => 'mid-schema']),
			],
			check: static function (string $uuid, ActionLookupOptions $options) use (&$seen): void {
				$seen = [$uuid, $options];
			}
		);

		$this->assertSame(['register' => 'new-reg', 'schema' => 'new-schema'], $trail->movedTo('uuid-1', self::FROM));
		$this->assertSame('uuid-1', $seen[0]);
		$this->assertSame([MoveObject::ACTION], $seen[1]->actions);
	}

	public function testReturnsNullWhenNoMoveLeftTheAskedAddress(): void {
		$trail = $this->trail(entries: [
			$this->move(from: ['register' => 'other', 'schema' => 'old-schema'], to: ['register' => 'new-reg', 'schema' => 'new-schema']),
			$this->move(from: ['register' => 'old-reg', 'schema' => 'other'], to: ['register' => 'new-reg', 'schema' => 'new-schema']),
		]);

		$this->assertNull($trail->movedTo('uuid-1', self::FROM));
	}

	public function testReturnsNullForARecordThatNeverMoved(): void {
		$this->assertNull($this->trail(entries: [])->movedTo('uuid-1', self::FROM));
	}

	public function testReturnsNullWhenTheNewestEntryHasNoTarget(): void {
		$trail = $this->trail(entries: [$this->move(from: self::FROM, to: null)]);

		$this->assertNull($trail->movedTo('uuid-1', self::FROM));
	}

	public function testCastsTheTargetAndFillsMissingPartsWithEmptyStrings(): void {
		$trail = $this->trail(entries: [$this->move(from: self::FROM, to: ['register' => 12])]);

		$this->assertSame(['register' => '12', 'schema' => ''], $trail->movedTo('uuid-1', self::FROM));
	}

	public function testAFailingLookupIsLoggedAndYieldsNull(): void {
		$history = $this->createMock(AuditHistoryInterface::class);
		$history->method('findObjectActions')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with($this->stringContains('db down'));

		$trail = new UrnMoveTrail(trail: $history, logger: $logger);

		$this->assertNull($trail->movedTo('uuid-1', self::FROM));
	}
}

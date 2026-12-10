<?php

/**
 * SyncConflict carries whether the local copy changed and both modification times.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Sync\SyncConflict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * SyncConflict carries whether the local copy changed and both modification times.
 */
#[CoversClass(SyncConflict::class)]
final class SyncConflictTest extends TestCase {
	public function testTimesDefaultToNull(): void {
		$conflict = new SyncConflict(localChanged: false);

		self::assertFalse($conflict->localChanged);
		self::assertNull($conflict->sourceModified);
		self::assertNull($conflict->localModified);
	}

	public function testCarriesBothTimes(): void {
		$source = new DateTimeImmutable('2026-01-01');
		$local  = new DateTimeImmutable('2026-02-01');

		$conflict = new SyncConflict(localChanged: true, sourceModified: $source, localModified: $local);

		self::assertTrue($conflict->localChanged);
		self::assertSame($source, $conflict->sourceModified);
		self::assertSame($local, $conflict->localModified);
	}
}

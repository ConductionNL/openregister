<?php

/**
 * AlbumLinkRun: the linking user, the album id and the album info fetched while
 * a photo album is linked to an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Service\AlbumLinkRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AlbumLinkRun::class)]
final class AlbumLinkRunTest extends TestCase {

	public function testItCarriesTheUserAndTheAlbumAndStartsWithoutInfo(): void {
		$run = new AlbumLinkRun(uid: 'alice', albumId: 42);

		$this->assertSame(expected: 'alice', actual: $run->uid);
		$this->assertSame(expected: 42, actual: $run->albumId);
		$this->assertNull(actual: $run->info);
	}//end testItCarriesTheUserAndTheAlbumAndStartsWithoutInfo()

	public function testTheFetchedInfoIsKeptOnTheRun(): void {
		$run       = new AlbumLinkRun(uid: 'alice', albumId: 42);
		$run->info = ['name' => 'Holiday', 'count' => 3];

		$this->assertSame(expected: ['name' => 'Holiday', 'count' => 3], actual: $run->info);
	}//end testTheFetchedInfoIsKeptOnTheRun()

	public function testTheUserAndTheAlbumCannotBeChanged(): void {
		$run = new AlbumLinkRun(uid: 'alice', albumId: 42);

		$this->expectException(exception: \Error::class);
		$run->albumId = 7;
	}//end testTheUserAndTheAlbumCannotBeChanged()
}//end class

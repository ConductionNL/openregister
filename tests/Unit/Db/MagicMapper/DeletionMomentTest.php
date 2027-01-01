<?php

/**
 * Direct test of the stateless deletion moment reader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\MagicMapper\DeletedFilter;
use OCA\OpenRegister\Db\MagicMapper\DeletionMoment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins DeletionMoment::of and that DeletedFilter::deletedAt answers the same.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\DeletionMoment::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\DeletedFilter::class)]
final class DeletionMomentTest extends TestCase {

	/**
	 * Markers and the moment they record, as an ATOM string or null.
	 *
	 * @return array<string, array{0: mixed, 1: string|null}>
	 */
	public static function markers(): array {
		return [
			'json deletedAt'     => ['{"deletedAt":"2026-12-01T10:00:00+00:00","deletedBy":"ines"}', '2026-12-01T10:00:00+00:00'],
			'json older deleted' => ['{"deleted":"2026-11-30T08:30:00+00:00"}', '2026-11-30T08:30:00+00:00'],
			'bare timestamp'     => ['2026-10-01T00:00:00+00:00', '2026-10-01T00:00:00+00:00'],
			'array marker'       => [['deletedAt' => '2026-09-01T12:00:00+00:00'], '2026-09-01T12:00:00+00:00'],
			'date object'        => [['deletedAt' => new DateTime('2026-08-01T00:00:00+00:00')], '2026-08-01T00:00:00+00:00'],
			'blank value'        => [['deletedAt' => '  '], null],
			'unparseable'        => [['deletedAt' => 'not a date'], null],
			'no moment'          => ['{"deletedBy":"ines"}', null],
			'not a marker'       => [42, null],
			'null'               => [null, null],
		];
	}//end markers()

	/**
	 * The recorded moment, the same from both entry points.
	 *
	 * @param mixed       $marker   The marker.
	 * @param string|null $expected The moment as ATOM, or null.
	 *
	 * @return void
	 */
	#[DataProvider('markers')]
	public function testTheMomentAMarkerRecords(mixed $marker, ?string $expected): void {
		$this->assertSame($expected, DeletionMoment::of($marker)?->format(DATE_ATOM));
		$this->assertSame($expected, DeletedFilter::deletedAt($marker)?->format(DATE_ATOM));
	}//end testTheMomentAMarkerRecords()
}//end class

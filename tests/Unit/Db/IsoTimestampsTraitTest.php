<?php

/**
 * IsoTimestampsTraitTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use DateTime;
use OCA\OpenRegister\Db\IsoTimestampsTrait;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * An entity's created and updated times format as ISO 8601, or null when unset.
 */
#[CoversTrait(\OCA\OpenRegister\Db\IsoTimestampsTrait::class)]
class IsoTimestampsTraitTest extends TestCase {

	/**
	 * A host with these times that exposes the trait's formatted values.
	 *
	 * @param DateTime|null $created The created time.
	 * @param DateTime|null $updated The updated time.
	 *
	 * @return object
	 */
	private static function host(?DateTime $created, ?DateTime $updated): object {
		return new class ($created, $updated) {
			use IsoTimestampsTrait;

			/**
			 * Constructor.
			 *
			 * @param DateTime|null $created The created time.
			 * @param DateTime|null $updated The updated time.
			 */
			public function __construct(
				protected ?DateTime $created,
				protected ?DateTime $updated,
			) {
			}//end __construct()

			/**
			 * Both formatted times.
			 *
			 * @return array{0: string|null, 1: string|null}
			 */
			public function formatted(): array {
				return [$this->getCreatedFormatted(), $this->getUpdatedFormatted()];
			}//end formatted()
		};
	}//end host()

	public function testBothTimesFormatAsIso8601(): void {
		$host = self::host(new DateTime('2026-12-01T08:00:00+01:00'), new DateTime('2026-12-28T10:15:30+00:00'));

		$this->assertSame(['2026-12-01T08:00:00+01:00', '2026-12-28T10:15:30+00:00'], $host->formatted());
	}//end testBothTimesFormatAsIso8601()

	public function testAnUnsetTimeIsNull(): void {
		$this->assertSame([null, '2026-12-28T10:15:30+00:00'], self::host(null, new DateTime('2026-12-28T10:15:30+00:00'))->formatted());
		$this->assertSame(['2026-12-01T08:00:00+01:00', null], self::host(new DateTime('2026-12-01T08:00:00+01:00'), null)->formatted());
	}//end testAnUnsetTimeIsNull()
}//end class

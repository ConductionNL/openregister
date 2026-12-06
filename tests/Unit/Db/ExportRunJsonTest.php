<?php

/**
 * Direct test of an export run's expiry and its serialised form.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

use DateTime;
use OCA\OpenRegister\Db\ExportRun;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins ExportRun::isExpiredAt(), isKept() and jsonSerialize().
 */
class ExportRunJsonTest extends TestCase {

	/**
	 * Expiry moments against a fixed now.
	 *
	 * @return array<string, array{string|null, bool}>
	 */
	public static function expiries(): array {
		return [
			'kept (no expiry)' => [null, false],
			'a second ago' => ['2026-12-05T11:59:59+00:00', true],
			'exactly now' => ['2026-12-05T12:00:00+00:00', true],
			'a second ahead' => ['2026-12-05T12:00:01+00:00', false],
		];
	}//end expiries()

	/**
	 * A run is expired from its expiry moment on; a kept run never expires.
	 *
	 * @param string|null $expiresAt The expiry moment, null when kept.
	 * @param bool        $expired   Whether the run is expired at noon.
	 *
	 * @return void
	 */
	#[DataProvider('expiries')]
	public function testIsExpiredAt(?string $expiresAt, bool $expired): void {
		$run = new ExportRun();
		if ($expiresAt !== null) {
			$run->setExpiresAt(new DateTime($expiresAt));
		}

		$this->assertSame($expired, $run->isExpiredAt(new DateTime('2026-12-05T12:00:00+00:00')));
		$this->assertSame($expiresAt === null, $run->isKept());
	}//end testIsExpiredAt()

	/**
	 * The register and schema names serialise as `register` and `schema`, in
	 * their own place, and `kept` follows `retentionSeconds`.
	 *
	 * @return void
	 */
	public function testKeysAreRenamedAndKeptFollowsRetention(): void {
		$run = new ExportRun();
		$run->setRegisterName('Zaken');
		$run->setSchemaName('Zaak');
		$json = $run->jsonSerialize();

		$this->assertSame(
			[
				'id',
				'uuid',
				'source',
				'profile',
				'actor',
				'register',
				'schema',
				'format',
				'filename',
				'rowCount',
				'fileId',
				'filePath',
				'downloadCount',
				'retentionSeconds',
				'kept',
				'status',
				'producedAt',
				'expiresAt',
				'created',
				'updated',
			],
			array_keys($json)
		);
		$this->assertSame('Zaken', $json['register']);
		$this->assertSame('Zaak', $json['schema']);
		$this->assertArrayNotHasKey('registerName', $json);
		$this->assertArrayNotHasKey('schemaName', $json);
	}//end testKeysAreRenamedAndKeptFollowsRetention()

	/**
	 * Defaults: available, zero rows and downloads, kept; datetimes as ISO 8601.
	 *
	 * @return void
	 */
	public function testDefaultsAndDatetimes(): void {
		$json = (new ExportRun())->jsonSerialize();
		$this->assertSame(ExportRun::STATUS_AVAILABLE, $json['status']);
		$this->assertSame(0, $json['rowCount']);
		$this->assertSame(0, $json['downloadCount']);
		$this->assertTrue($json['kept']);
		$this->assertNull($json['expiresAt']);

		$run = new ExportRun();
		$run->setExpiresAt(new DateTime('2026-12-06T08:00:00+00:00'));
		$json = $run->jsonSerialize();
		$this->assertFalse($json['kept']);
		$this->assertSame('2026-12-06T08:00:00+00:00', $json['expiresAt']);
	}//end testDefaultsAndDatetimes()
}//end class

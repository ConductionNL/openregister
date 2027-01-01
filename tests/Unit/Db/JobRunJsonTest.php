<?php

/**
 * Direct test of a job run's short name and its serialised form.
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
use OCA\OpenRegister\Db\JobRun;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins JobRun::shortName() and jsonSerialize().
 */
class JobRunJsonTest extends TestCase {

	/**
	 * Job classes and their short names.
	 *
	 * @return array<string, array{string|null, string}>
	 */
	public static function classes(): array {
		return [
			'namespaced' => ['OCA\\OpenRegister\\BackgroundJob\\SyncJob', 'SyncJob'],
			'global' => ['SyncJob', 'SyncJob'],
			'leading backslash' => ['\\SyncJob', 'SyncJob'],
			'unset' => [null, ''],
		];
	}//end classes()

	/**
	 * The short name is the part after the last backslash.
	 *
	 * @param string|null $class The job class.
	 * @param string      $short The short name.
	 *
	 * @return void
	 */
	#[DataProvider('classes')]
	public function testShortName(?string $class, string $short): void {
		$run = new JobRun();
		if ($class !== null) {
			$run->setJobClass($class);
		}

		$this->assertSame($short, $run->shortName());
		$this->assertSame($short, $run->jsonSerialize()['name']);
	}//end testShortName()

	/**
	 * Stored details and what they serialise to.
	 *
	 * @return array<string, array{string|null, array|null}>
	 */
	public static function details(): array {
		return [
			'object' => ['{"processed":3}', ['processed' => 3]],
			'list' => ['[1,2]', [1, 2]],
			'scalar' => ['5', null],
			'empty' => ['', null],
			'null' => [null, null],
			'corrupt' => ['{broken', null],
		];
	}//end details()

	/**
	 * Details are decoded, and anything but an array is null.
	 *
	 * @param string|null $stored   The stored text.
	 * @param array|null  $expected The serialised value.
	 *
	 * @return void
	 */
	#[DataProvider('details')]
	public function testDetailsAreDecoded(?string $stored, ?array $expected): void {
		$run = new JobRun();
		$run->setDetails($stored);
		$this->assertSame($expected, $run->jsonSerialize()['details']);
	}//end testDetailsAreDecoded()

	/**
	 * `jobClass` serialises as `job`, in its own place, followed by `name`.
	 *
	 * @return void
	 */
	public function testKeyOrder(): void {
		$run = new JobRun();
		$run->setJobClass('OCA\\OpenRegister\\BackgroundJob\\SyncJob');
		$run->setStarted(new DateTime('2026-12-05T10:00:00+00:00'));
		$json = $run->jsonSerialize();

		$this->assertSame(
			['id', 'job', 'name', 'argumentDigest', 'started', 'ended', 'durationMs', 'outcome', 'message', 'details', 'cause', 'actor'],
			array_keys($json)
		);
		$this->assertSame('OCA\\OpenRegister\\BackgroundJob\\SyncJob', $json['job']);
		$this->assertSame('2026-12-05T10:00:00+00:00', $json['started']);
		$this->assertNull($json['ended']);
	}//end testKeyOrder()
}//end class

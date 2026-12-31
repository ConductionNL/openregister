<?php

/**
 * LockTermsTest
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
use OCA\OpenRegister\Db\LockTerms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Lock terms write the stored lock payload: a run lock when a run uuid is given, a user lock otherwise.
 */
#[CoversClass(\OCA\OpenRegister\Db\LockTerms::class)]
class LockTermsTest extends TestCase {

	public function testWithoutARunTheLockIsTheUsersWithTheDefaultHour(): void {
		$payload = (new LockTerms())->payloadFor(userId: 'alice', now: new DateTime('2026-12-28T10:15:00+00:00'));

		$this->assertSame(
			[
				'kind'     => 'user',
				'runUuid'  => null,
				'user'     => 'alice',
				'process'  => null,
				'created'  => '2026-12-28T10:15:00+00:00',
				'duration' => 3600,
			],
			$payload
		);
	}//end testWithoutARunTheLockIsTheUsersWithTheDefaultHour()

	public function testARunUuidMakesItARunLockWithTheUuidTrimmed(): void {
		$terms   = new LockTerms(process: 'import', duration: 600, runUuid: '  0f6c1a2e-run  ');
		$payload = $terms->payloadFor(userId: 'alice', now: new DateTime('2026-12-28T10:15:00+00:00'));

		$this->assertSame('run', $payload['kind']);
		$this->assertSame('0f6c1a2e-run', $payload['runUuid']);
		$this->assertSame('import', $payload['process']);
		$this->assertSame(600, $payload['duration']);
		$this->assertSame('alice', $payload['user']);
	}//end testARunUuidMakesItARunLockWithTheUuidTrimmed()

	public function testABlankRunUuidStaysAUserLock(): void {
		$payload = (new LockTerms(runUuid: '   '))->payloadFor(userId: 'bob', now: new DateTime('2026-12-28T10:15:00+00:00'));

		$this->assertSame('user', $payload['kind']);
	}//end testABlankRunUuidStaysAUserLock()

	public function testANullDurationIsKept(): void {
		$payload = (new LockTerms(duration: null))->payloadFor(userId: 'bob', now: new DateTime('2026-12-28T10:15:00+00:00'));

		$this->assertNull($payload['duration']);
	}//end testANullDurationIsKept()
}//end class

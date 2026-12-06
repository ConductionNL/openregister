<?php

/**
 * Direct test of a calendar feed token's liveness and serialised form.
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
use OCA\OpenRegister\Db\CalendarFeedToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins CalendarFeedToken::isLive() and the serialised `live` flag.
 */
class CalendarFeedTokenLiveTest extends TestCase {

	/**
	 * Revocation and expiry against a fixed noon.
	 *
	 * @return array<string, array{string|null, string|null, bool}>
	 */
	public static function moments(): array {
		return [
			'open-ended' => [null, null, true],
			'expires a second ahead' => [null, '2026-12-05T12:00:01+00:00', true],
			'expires exactly now' => [null, '2026-12-05T12:00:00+00:00', false],
			'expired' => [null, '2026-12-04T12:00:00+00:00', false],
			'revoked' => ['2026-12-05T09:00:00+00:00', null, false],
			'revoked, expiry ahead' => ['2026-12-05T09:00:00+00:00', '2027-01-01T00:00:00+00:00', false],
		];
	}//end moments()

	/**
	 * A feed token is live until it is revoked or its expiry moment arrives.
	 *
	 * @param string|null $revokedAt When it was revoked.
	 * @param string|null $expiresAt When it expires.
	 * @param bool        $live      Whether it is live at noon.
	 *
	 * @return void
	 */
	#[DataProvider('moments')]
	public function testIsLive(?string $revokedAt, ?string $expiresAt, bool $live): void {
		$token = new CalendarFeedToken();
		if ($revokedAt !== null) {
			$token->setRevokedAt(new DateTime($revokedAt));
		}

		if ($expiresAt !== null) {
			$token->setExpiresAt(new DateTime($expiresAt));
		}

		$this->assertSame($live, $token->isLive(new DateTime('2026-12-05T12:00:00+00:00')));
	}//end testIsLive()

	/**
	 * Without a moment, isLive() asks about now, and `live` in the serialised
	 * form says the same.
	 *
	 * @return void
	 */
	public function testLiveDefaultsToNow(): void {
		$open = new CalendarFeedToken();
		$this->assertTrue($open->isLive());
		$this->assertTrue($open->jsonSerialize()['live']);

		$past = new CalendarFeedToken();
		$past->setExpiresAt(new DateTime('-1 minute'));
		$this->assertFalse($past->isLive());
		$this->assertFalse($past->jsonSerialize()['live']);

		$future = new CalendarFeedToken();
		$future->setExpiresAt(new DateTime('+1 hour'));
		$this->assertTrue($future->jsonSerialize()['live']);
	}//end testLiveDefaultsToNow()

	/**
	 * The serialised keys and datetime format.
	 *
	 * @return void
	 */
	public function testJsonSerialize(): void {
		$token = new CalendarFeedToken();
		$token->setToken('feed');
		$token->setUserId('bob');
		$token->setScopeType(CalendarFeedToken::SCOPE_SCHEMA);
		$token->setScopeId('12');
		$token->setLastReadAt(new DateTime('2026-12-05T07:15:00+00:00'));
		$json = $token->jsonSerialize();

		$this->assertSame(
			['id', 'token', 'userId', 'scopeType', 'scopeId', 'label', 'createdAt', 'expiresAt', 'revokedAt', 'lastReadAt', 'live'],
			array_keys($json)
		);
		$this->assertSame(CalendarFeedToken::SCOPE_SCHEMA, $json['scopeType']);
		$this->assertSame('2026-12-05T07:15:00+00:00', $json['lastReadAt']);
		$this->assertNull($json['revokedAt']);
	}//end testJsonSerialize()
}//end class

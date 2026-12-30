<?php

/**
 * Direct tests for OAuth2TokenSet::withAccountOf(): the account is replaced by its three string fields, and the
 * tokens, scopes, raw response and moment of issue are carried over unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Service\Credential\OAuth2TokenSet;
use OCA\OpenRegister\Service\Credential\TokenResponseOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2Issuance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2Tokens::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\TokenResponseOptions::class)]
final class OAuth2TokenSetWithAccountOfTest extends TestCase {

	/**
	 * A token set issued at a fixed moment, with an account already set.
	 *
	 * @return OAuth2TokenSet
	 */
	private static function issued(): OAuth2TokenSet {
		return OAuth2TokenSet::fromResponse(
			['access_token' => 'at-1', 'refresh_token' => 'rt-1', 'expires_in' => 3600, 'scope' => 'read write', 'extra' => 'kept'],
			new TokenResponseOptions(now: new DateTimeImmutable('2026-09-04T12:00:00+00:00'))
		)->withAccount('1', '@old', 'Old');
	}

	/**
	 * Only the account changes; everything else in the stored form stays as it was.
	 *
	 * @return void
	 */
	public function testOnlyTheAccountChanges(): void {
		$before = self::issued();
		$after  = $before->withAccountOf(['id' => '42', 'handle' => '@example', 'displayName' => 'Example']);

		$this->assertSame(['id' => '42', 'handle' => '@example', 'displayName' => 'Example'], $after->getAccount());
		$this->assertSame(['read', 'write'], $after->getScopes());
		$this->assertSame('at-1', $after->getAccessToken());
		$this->assertSame('rt-1', $after->getRefreshToken());
		$expected = json_decode($before->toStoredJson(), true);
		$expected['account'] = ['id' => '42', 'handle' => '@example', 'displayName' => 'Example'];
		$this->assertSame($expected, json_decode($after->toStoredJson(), true));
		$this->assertSame(['id' => '1', 'handle' => '@old', 'displayName' => 'Old'], $before->getAccount());
		$this->assertSame(['read', 'write'], $before->getScopes());
		$this->assertNotSame($before, $after);
	}

	/**
	 * Missing fields become empty strings, extra keys are dropped, scalars are cast to strings.
	 *
	 * @return void
	 */
	public function testTheAccountIsNormalisedToItsThreeFields(): void {
		$set = self::issued();

		$this->assertSame(['id' => '', 'handle' => '', 'displayName' => ''], $set->withAccountOf([])->getAccount());
		$this->assertSame(
			['id' => '7', 'handle' => '', 'displayName' => 'Seven'],
			$set->withAccountOf(['displayName' => 'Seven', 'id' => 7, 'email' => 'x@example.org'])->getAccount()
		);
		$this->assertSame(['id' => '', 'handle' => '@h', 'displayName' => ''], $set->withAccountOf(['handle' => '@h', 'id' => null])->getAccount());
	}

	/**
	 * withAccount() is withAccountOf() over its three arguments.
	 *
	 * @return void
	 */
	public function testWithAccountIsTheSameAsWithAccountOf(): void {
		$set = self::issued();

		$this->assertSame(
			$set->withAccountOf(['id' => '42', 'handle' => '@example', 'displayName' => 'Example'])->toStoredJson(),
			$set->withAccount('42', '@example', 'Example')->toStoredJson()
		);
	}
}//end class

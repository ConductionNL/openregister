<?php

/**
 * Direct test of a case token's validity and serialised form.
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
use OCA\OpenRegister\Db\CaseToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins CaseToken::isValidAt() and jsonSerialize().
 */
class CaseTokenValidityTest extends TestCase {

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
			'expired' => [null, '2026-12-05T11:00:00+00:00', false],
			'revoked, no expiry' => ['2026-12-05T09:00:00+00:00', null, false],
			'revoked, expiry ahead' => ['2026-12-05T09:00:00+00:00', '2026-12-06T00:00:00+00:00', false],
		];
	}//end moments()

	/**
	 * A token is valid until it is revoked or its expiry moment arrives.
	 *
	 * @param string|null $revokedAt When it was revoked.
	 * @param string|null $expiresAt When it expires.
	 * @param bool        $valid     Whether it is valid at noon.
	 *
	 * @return void
	 */
	#[DataProvider('moments')]
	public function testIsValidAt(?string $revokedAt, ?string $expiresAt, bool $valid): void {
		$token = new CaseToken();
		if ($revokedAt !== null) {
			$token->setRevokedAt(new DateTime($revokedAt));
		}

		if ($expiresAt !== null) {
			$token->setExpiresAt(new DateTime($expiresAt));
		}

		$this->assertSame($valid, $token->isValidAt(new DateTime('2026-12-05T12:00:00+00:00')));
	}//end testIsValidAt()

	/**
	 * The serialised form: every column, datetimes as ATOM, unset ones null.
	 *
	 * @return void
	 */
	public function testJsonSerialize(): void {
		$token = new CaseToken();
		$token->setToken('t0k3n');
		$token->setObjectUuid('obj-1');
		$token->setRegisterId(3);
		$token->setSchemaId(7);
		$token->setLabel('Bezwaar');
		$token->setCreatedBy('alice');
		$token->setCreatedAt(new DateTime('2026-12-01T08:30:00+00:00'));

		$this->assertSame(
			[
				'id' => null,
				'token' => 't0k3n',
				'objectUuid' => 'obj-1',
				'registerId' => 3,
				'schemaId' => 7,
				'label' => 'Bezwaar',
				'createdBy' => 'alice',
				'createdAt' => '2026-12-01T08:30:00+00:00',
				'expiresAt' => null,
				'revokedAt' => null,
			],
			$token->jsonSerialize()
		);
	}//end testJsonSerialize()
}//end class

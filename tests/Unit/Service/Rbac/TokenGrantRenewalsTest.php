<?php

/**
 * Renewing a grant is recorded: a changed end date appends one entry, nothing else does.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use OCA\OpenRegister\Service\Rbac\TokenGrantRenewals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\TokenGrantRenewals::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class TokenGrantRenewalsTest extends TestCase {

	private const AT = '2026-11-17T10:00:00+00:00';

	public function testAChangedEndDateAppendsOneRenewal(): void {
		$renewals = (new TokenGrantRenewals(actor: 'admin', at: self::AT))->after(
			stored: [ObjectGrantsInterface::TOKEN_GRANT_KEY => ['verbs' => ['read'], 'expiresAt' => '2026-12-01T00:00:00+00:00'], TokenGrantRenewals::KEY => []],
			grant: ['verbs' => ['read'], 'expiresAt' => '2027-03-01T00:00:00+00:00']
		);

		$this->assertSame(
			[['by' => 'admin', 'at' => self::AT, 'from' => '2026-12-01T00:00:00+00:00', 'expiresAt' => '2027-03-01T00:00:00+00:00']],
			$renewals
		);
	}

	public function testAnUnchangedEndDateKeepsTheRenewalsAsTheyWere(): void {
		$earlier = [['by' => 'a', 'at' => 'x', 'from' => null, 'expiresAt' => '2026-12-01T00:00:00+00:00']];

		$renewals = (new TokenGrantRenewals(actor: 'admin', at: self::AT))->after(
			stored: [ObjectGrantsInterface::TOKEN_GRANT_KEY => ['verbs' => ['read'], 'expiresAt' => '2026-12-01T00:00:00+00:00'], TokenGrantRenewals::KEY => $earlier],
			grant: ['verbs' => ['read', 'update'], 'expiresAt' => '2026-12-01T00:00:00+00:00']
		);

		$this->assertSame($earlier, $renewals);
	}

	public function testAFirstGrantIsAnIssueNotARenewal(): void {
		$renewals = (new TokenGrantRenewals(actor: 'admin', at: self::AT))->after(
			stored: [ObjectGrantsInterface::TOKEN_GRANT_KEY => null, TokenGrantRenewals::KEY => null],
			grant: ['verbs' => ['read'], 'expiresAt' => '2027-03-01T00:00:00+00:00']
		);

		$this->assertSame([], $renewals);
	}

	public function testOnlyTheLastTwentyAreKeptAndDamagedEntriesAreDropped(): void {
		$earlier = ['not-an-entry'];
		for ($i = 0; $i < TokenGrantRenewals::MAX; $i++) {
			$earlier[] = ['by' => 'a', 'at' => (string) $i, 'from' => null, 'expiresAt' => null];
		}

		$renewals = (new TokenGrantRenewals(actor: 'admin', at: self::AT))->after(
			stored: [ObjectGrantsInterface::TOKEN_GRANT_KEY => ['expiresAt' => '2026-12-01T00:00:00+00:00'], TokenGrantRenewals::KEY => $earlier],
			grant: ['expiresAt' => '2027-03-01T00:00:00+00:00']
		);

		$this->assertCount(TokenGrantRenewals::MAX, $renewals);
		$this->assertSame('1', $renewals[0]['at']);
		$this->assertSame(self::AT, $renewals[TokenGrantRenewals::MAX - 1]['at']);
	}
}

<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Service\Delegation\DelegationVerdict}.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Delegation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Delegation;

use OCA\OpenRegister\Db\DelegationGrant;
use OCA\OpenRegister\Service\Delegation\DelegationVerdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The answer to "may this principal act as that one": each factory sets the permission, the reason,
 * the detail and the grant, and only some refusals let the caller ask for consent.
 */
#[CoversClass(\OCA\OpenRegister\Service\Delegation\DelegationVerdict::class)]
#[UsesClass(\OCA\OpenRegister\Db\DelegationGrant::class)]
class DelegationVerdictTest extends TestCase {

	/**
	 * Acting as yourself is permitted, with no grant behind it.
	 *
	 * @return void
	 */
	public function testSelfIsPermittedWithoutAGrant(): void {
		$verdict = DelegationVerdict::self();

		$this->assertTrue($verdict->permitted);
		$this->assertSame(DelegationVerdict::REASON_SELF, $verdict->reason);
		$this->assertSame('A principal acting as themselves is not delegation.', $verdict->detail);
		$this->assertNull($verdict->grant);
		$this->assertFalse($verdict->mayRequestConsent());
	}//end testSelfIsPermittedWithoutAGrant()

	/**
	 * A granted verdict carries its grant and names the principal, the one acted as and who granted it.
	 *
	 * @return void
	 */
	public function testGrantedCarriesTheGrantAndNamesTheParties(): void {
		$grant = new DelegationGrant();
		$grant->setPrincipal('alice');
		$grant->setActingAs('team-finance');
		$grant->setGrantedBy('bob');

		$verdict = DelegationVerdict::granted($grant);

		$this->assertTrue($verdict->permitted);
		$this->assertSame(DelegationVerdict::REASON_GRANTED, $verdict->reason);
		$this->assertSame('"alice" may act as "team-finance" under a grant given by "bob".', $verdict->detail);
		$this->assertSame($grant, $verdict->grant);
		$this->assertFalse($verdict->mayRequestConsent());
	}//end testGrantedCarriesTheGrantAndNamesTheParties()

	/**
	 * A grant without a granter is described as given by an administrator.
	 *
	 * @return void
	 */
	public function testGrantedWithoutGranterNamesAnAdministrator(): void {
		$grant = new DelegationGrant();
		$grant->setPrincipal('alice');
		$grant->setActingAs('team-finance');

		$verdict = DelegationVerdict::granted($grant);

		$this->assertSame('"alice" may act as "team-finance" under a grant given by "an administrator".', $verdict->detail);
	}//end testGrantedWithoutGranterNamesAnAdministrator()

	/**
	 * A refusal is not permitted, keeps the reason and detail it was given, and has no grant.
	 *
	 * @return void
	 */
	public function testRefusedKeepsReasonAndDetail(): void {
		$verdict = DelegationVerdict::refused(DelegationVerdict::REASON_DENIED, 'The request was denied.');

		$this->assertFalse($verdict->permitted);
		$this->assertSame(DelegationVerdict::REASON_DENIED, $verdict->reason);
		$this->assertSame('The request was denied.', $verdict->detail);
		$this->assertNull($verdict->grant);
	}//end testRefusedKeepsReasonAndDetail()

	/**
	 * Which refusal reasons let the caller ask the other party for consent.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function consentCases(): array {
		return [
			'none'         => [DelegationVerdict::REASON_NONE, true],
			'expired'      => [DelegationVerdict::REASON_EXPIRED, true],
			'out of scope' => [DelegationVerdict::REASON_OUT_OF_SCOPE, true],
			'pending'      => [DelegationVerdict::REASON_PENDING, false],
			'denied'       => [DelegationVerdict::REASON_DENIED, false],
			'revoked'      => [DelegationVerdict::REASON_REVOKED, false],
			'unnamed'      => [DelegationVerdict::REASON_UNNAMED, false],
			'unreadable'   => [DelegationVerdict::REASON_UNREADABLE, false],
		];
	}//end consentCases()

	/**
	 * Consent may be requested only when there is no grant yet, it expired, or it does not cover the scope.
	 *
	 * @param string $reason   The refusal reason.
	 * @param bool   $expected Whether consent may be requested.
	 *
	 * @return void
	 */
	#[DataProvider('consentCases')]
	public function testMayRequestConsentOnlyForRecoverableRefusals(string $reason, bool $expected): void {
		$this->assertSame($expected, DelegationVerdict::refused($reason, 'detail')->mayRequestConsent());
	}//end testMayRequestConsentOnlyForRecoverableRefusals()

}//end class

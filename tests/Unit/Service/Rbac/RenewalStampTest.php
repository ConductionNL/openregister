<?php

declare(strict_types=1);

/**
 * RenewalStamp: who renewed a token grant, and when.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\RenewalStamp;
use OCA\OpenRegister\Service\Rbac\TokenGrantRenewals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RenewalStamp.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */
#[CoversClass(RenewalStamp::class)]
#[UsesClass(TokenGrantRenewals::class)]
class RenewalStampTest extends TestCase {

	/**
	 * The actor and the moment are kept as given.
	 *
	 * @return void
	 */
	public function testItKeepsTheActorAndTheMoment(): void {
		$stamp = new RenewalStamp(actor: 'admin', at: '2026-11-17T10:00:00+00:00');

		$this->assertSame('admin', $stamp->actor);
		$this->assertSame('2026-11-17T10:00:00+00:00', $stamp->at);
	}//end testItKeepsTheActorAndTheMoment()

	/**
	 * A renewal entry records the stamp as its `by` and `at`.
	 *
	 * @return void
	 */
	public function testARenewalRecordsTheStampAsByAndAt(): void {
		$renewals = TokenGrantRenewals::after(
			previousGrant: ['expiresAt' => '2026-12-01T00:00:00+00:00'],
			grant: ['expiresAt' => '2027-03-01T00:00:00+00:00'],
			renewals: [],
			stamp: new RenewalStamp(actor: 'chris', at: '2026-12-27T04:00:00+00:00')
		);

		$this->assertSame('chris', $renewals[0]['by']);
		$this->assertSame('2026-12-27T04:00:00+00:00', $renewals[0]['at']);
	}//end testARenewalRecordsTheStampAsByAndAt()
}//end class

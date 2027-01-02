<?php

/**
 * A standing grant is re-checked at every use.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Delegation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/standing-service-account-grants/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Delegation;

use DateTime;
use OCA\OpenRegister\Db\DelegationGrant;
use OCA\OpenRegister\Db\DelegationGrantMapperInterface;
use OCA\OpenRegister\Service\Delegation\DelegationRequest;
use OCA\OpenRegister\Service\Delegation\DelegationResolver;
use OCA\OpenRegister\Service\Delegation\DelegationVerdict;
use OCA\OpenRegister\Service\Delegation\ServiceAccounts;
use OCA\OpenRegister\Service\Delegation\StandingGrantConditions;
use OCP\IAppConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A standing grant permits only while its principal is an admin and its account a service account.
 */
class StandingGrantConditionsTest extends TestCase {

	/**
	 * Administrators.
	 *
	 * @var string[]
	 */
	private array $admins = ['cluade'];

	/**
	 * Members of the service group.
	 *
	 * @var string[]
	 */
	private array $service = ['integriq-sync'];

	/**
	 * A standing grant from cluade over integriq-sync.
	 *
	 * @return DelegationGrant The grant.
	 */
	private static function standing(): DelegationGrant {
		$grant = new DelegationGrant();
		$grant->setPrincipal('cluade');
		$grant->setActingAs('integriq-sync');
		$grant->setStatus(DelegationGrant::STATUS_GRANTED);
		$grant->setScope(['flow' => 'jira-sync']);
		return $grant;
	}//end standing()

	/**
	 * The verdict for cluade acting as integriq-sync on the jira-sync flow.
	 *
	 * @param boolean $wired Whether the standing conditions are wired.
	 *
	 * @return DelegationVerdict The verdict.
	 */
	private function verdict(bool $wired = true): DelegationVerdict {
		$store = $this->createMock(DelegationGrantMapperInterface::class);
		$store->method('findFor')->willReturn([self::standing()]);

		$resolver = new DelegationResolver($store, $this->createMock(LoggerInterface::class), ($wired === true ? $this->conditions() : null));

		return $resolver->resolve(
			new DelegationRequest(principal: 'cluade', actingAs: 'integriq-sync', scope: ['flow' => 'jira-sync'], now: new DateTime('2030-01-01'))
		);
	}//end verdict()

	/**
	 * The conditions over the current admin and service sets.
	 *
	 * @return StandingGrantConditions The conditions.
	 */
	private function conditions(): StandingGrantConditions {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('service');

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(fn (string $uid): bool => in_array($uid, $this->admins, true));
		$groups->method('isInGroup')->willReturnCallback(fn (string $uid): bool => in_array($uid, $this->service, true));

		return new StandingGrantConditions(new ServiceAccounts($config, $groups), $groups);
	}//end conditions()

	/**
	 * While both facts hold, the standing grant permits.
	 *
	 * @return void
	 */
	public function testAStandingGrantPermitsWhileItsFactsHold(): void {
		$this->assertTrue($this->verdict()->permitted);
	}//end testAStandingGrantPermitsWhileItsFactsHold()

	/**
	 * A principal who is no longer an administrator is refused.
	 *
	 * @return void
	 */
	public function testADemotedPrincipalIsRefused(): void {
		$this->admins = [];

		$verdict = $this->verdict();

		$this->assertFalse($verdict->permitted);
		$this->assertSame(DelegationVerdict::REASON_EXPIRED, $verdict->reason);
	}//end testADemotedPrincipalIsRefused()

	/**
	 * An account that left the service group is refused.
	 *
	 * @return void
	 */
	public function testAnAccountThatLeftTheServiceGroupIsRefused(): void {
		$this->service = [];

		$this->assertFalse($this->verdict()->permitted);
	}//end testAnAccountThatLeftTheServiceGroupIsRefused()

	/**
	 * Without the conditions wired, no grant without an expiry is live.
	 *
	 * @return void
	 */
	public function testWithoutConditionsAStandingGrantIsNeverLive(): void {
		$this->assertFalse($this->verdict(wired: false)->permitted);
	}//end testWithoutConditionsAStandingGrantIsNeverLive()

	/**
	 * A grant with an expiry has no further conditions.
	 *
	 * @return void
	 */
	public function testAnAnsweredGrantHasNoFurtherConditions(): void {
		$this->admins  = [];
		$this->service = [];
		$grant         = self::standing();
		$grant->setExpiresAt(new DateTime('2099-01-01'));

		$this->assertTrue($this->conditions()->hold($grant));
	}//end testAnAnsweredGrantHasNoFurtherConditions()
}//end class

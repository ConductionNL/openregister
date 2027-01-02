<?php

/**
 * Standing grants over service accounts.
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
use InvalidArgumentException;
use OCA\OpenRegister\Db\DelegationGrant;
use OCA\OpenRegister\Db\DelegationGrantMapper;
use OCA\OpenRegister\Service\Delegation\ConsentRequest;
use OCA\OpenRegister\Service\Delegation\DelegationCaller;
use OCA\OpenRegister\Service\Delegation\DelegationConsentEnvironment;
use OCA\OpenRegister\Service\Delegation\DelegationConsentService;
use OCA\OpenRegister\Service\Delegation\ServiceAccounts;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

/**
 * An administrator grants over a service account without its answer; nobody grants over a person that way.
 */
class StandingGrantTest extends TestCase {

	/**
	 * Grants inserted by the service under test.
	 *
	 * @var DelegationGrant[]
	 */
	private array $inserted = [];

	/**
	 * The fixed moment.
	 *
	 * @var DateTime
	 */
	private DateTime $now;

	/**
	 * Reset state.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->inserted = [];
		$this->now      = new DateTime('2026-12-24 12:00:00');
	}//end setUp()

	/**
	 * The service, with `integriq-sync` in the `service` group and `mayor` outside it.
	 *
	 * @param boolean $withServiceAccounts Whether service accounts are wired at all.
	 *
	 * @return DelegationConsentService The service.
	 */
	private function service(bool $withServiceAccounts = true): DelegationConsentService {
		$mapper = $this->createMock(DelegationGrantMapper::class);
		$mapper->method('insert')->willReturnCallback(
			function (DelegationGrant $grant): DelegationGrant {
				$this->inserted[] = $grant;
				return $grant;
			}
		);
		$mapper->method('findFor')->willReturnCallback(fn (): array => $this->inserted);
		$mapper->method('update')->willReturnCallback(static fn (DelegationGrant $grant): DelegationGrant => $grant);

		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('getDateTime')->willReturnCallback(fn (): DateTime => clone $this->now);

		$accounts = null;
		if ($withServiceAccounts === true) {
			$accounts = $this->serviceAccounts(group: 'service');
		}

		return new DelegationConsentService($mapper, new DelegationConsentEnvironment($clock, $accounts));
	}//end service()

	/**
	 * Service accounts configured with the given group.
	 *
	 * @param string $group The configured group.
	 *
	 * @return ServiceAccounts The membership check.
	 */
	private function serviceAccounts(string $group): ServiceAccounts {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($group);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $gid): bool => ($uid === 'integriq-sync' && $gid === 'service')
		);

		return new ServiceAccounts($config, $groups);
	}//end serviceAccounts()

	/**
	 * A standing request by the admin `cluade`.
	 *
	 * @param string $actingAs The identity.
	 *
	 * @return ConsentRequest The request.
	 */
	private function ask(string $actingAs): ConsentRequest {
		return new ConsentRequest(principal: 'cluade', actingAs: $actingAs, scope: ['flow' => 'jira-sync'], reason: 'Jira sync');
	}//end ask()

	/**
	 * An administrator grants over a service-account member: granted, no expiry, attributed.
	 *
	 * @return void
	 */
	public function testAnAdministratorGrantsOverAServiceAccount(): void {
		$grant = $this->service()->grantStanding($this->ask(actingAs: 'integriq-sync'), new DelegationCaller('cluade', true));

		$this->assertSame(DelegationGrant::STATUS_GRANTED, $grant->getStatus());
		$this->assertNull($grant->getExpiresAt());
		$this->assertSame('cluade', $grant->getGrantedBy());
		$this->assertSame(['flow' => 'jira-sync'], $grant->getScope());
		$this->assertTrue($grant->isLiveAt(new DateTime('2030-01-01')));
		$this->assertCount(1, $this->inserted);
		$this->assertTrue($this->service()->describe($grant)['standing']);
	}//end testAnAdministratorGrantsOverAServiceAccount()

	/**
	 * A standing grant over a person is refused, even by an administrator.
	 *
	 * @return void
	 */
	public function testAStandingGrantOverAPersonIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('not a service account');

		try {
			$this->service()->grantStanding($this->ask(actingAs: 'mayor'), new DelegationCaller('cluade', true));
		} finally {
			$this->assertSame([], $this->inserted);
		}
	}//end testAStandingGrantOverAPersonIsRefused()

	/**
	 * A non-administrator may not give a standing grant, not even over a service account.
	 *
	 * @return void
	 */
	public function testANonAdministratorIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Only an administrator');

		$this->service()->grantStanding($this->ask(actingAs: 'integriq-sync'), new DelegationCaller('cluade', false));
	}//end testANonAdministratorIsRefused()

	/**
	 * Without the service-account check wired, every standing grant is refused.
	 *
	 * @return void
	 */
	public function testWithoutServiceAccountsEveryStandingGrantIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->service(withServiceAccounts: false)->grantStanding($this->ask(actingAs: 'integriq-sync'), new DelegationCaller('cluade', true));
	}//end testWithoutServiceAccountsEveryStandingGrantIsRefused()

	/**
	 * An empty configured group means nobody is a service account.
	 *
	 * @return void
	 */
	public function testAnEmptyGroupNamesNoServiceAccount(): void {
		$this->assertFalse($this->serviceAccounts(group: '')->contains('integriq-sync'));
		$this->assertTrue($this->serviceAccounts(group: 'service')->contains('integriq-sync'));
	}//end testAnEmptyGroupNamesNoServiceAccount()

	/**
	 * Revoking a standing grant stops it: the next run finds it not live.
	 *
	 * @return void
	 */
	public function testRevokingAStandingGrantStopsTheNextRun(): void {
		$service = $this->service();
		$grant   = $service->grantStanding($this->ask(actingAs: 'integriq-sync'), new DelegationCaller('cluade', true));

		$revoked = $service->revoke($grant, new DelegationCaller('cluade', true));

		$this->assertFalse($revoked->isLiveAt(clone $this->now));
		$this->assertFalse($service->describe($revoked)['standing']);
	}//end testRevokingAStandingGrantStopsTheNextRun()

	/**
	 * A person's answered grant keeps its 30-day default and is not standing.
	 *
	 * @return void
	 */
	public function testAPersonsGrantKeepsItsThirtyDayDefault(): void {
		$service = $this->service();
		$pending = $service->request('alice', 'mayor', [], 'meeting');

		$granted = $service->answer($pending, new DelegationCaller('mayor', false), true);

		$this->assertSame('2027-01-23', $granted->getExpiresAt()?->format('Y-m-d'));
		$this->assertFalse($service->describe($granted)['standing']);
	}//end testAPersonsGrantKeepsItsThirtyDayDefault()

	/**
	 * A standing grant without a scope is refused: it would cover every action.
	 *
	 * @return void
	 */
	public function testAnUnscopedStandingGrantIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('needs a scope');

		$ask = new ConsentRequest(principal: 'cluade', actingAs: 'integriq-sync', scope: [], reason: 'Jira sync');
		$this->service()->grantStanding($ask, new DelegationCaller('cluade', true));
	}//end testAnUnscopedStandingGrantIsRefused()

	/**
	 * Granting the same standing grant again returns the live one instead of storing a second.
	 *
	 * @return void
	 */
	public function testARepeatedStandingGrantReusesTheLiveOne(): void {
		$service = $this->service();
		$first   = $service->grantStanding($this->ask(actingAs: 'integriq-sync'), new DelegationCaller('cluade', true));
		$second  = $service->grantStanding($this->ask(actingAs: 'integriq-sync'), new DelegationCaller('cluade', true));

		$this->assertSame($first, $second);
		$this->assertCount(1, $this->inserted);
	}//end testARepeatedStandingGrantReusesTheLiveOne()
}//end class

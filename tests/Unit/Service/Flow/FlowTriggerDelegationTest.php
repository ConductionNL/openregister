<?php

/**
 * Unit tests for FlowTriggerDelegation: the saving user and the runAs delegation stamp.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;


use OCA\OpenRegister\Service\Delegation\DelegationVerdicts;
use InvalidArgumentException;
use OCA\OpenRegister\Db\DelegationGrant;
use OCA\OpenRegister\Service\Delegation\DelegationService;
use OCA\OpenRegister\Service\Delegation\DelegationVerdict;
use OCA\OpenRegister\Service\Flow\FlowTriggerDelegation;
use OCA\OpenRegister\Service\Flow\FlowTriggerValidator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The delegation half of saving a trigger, on its own.
 */
final class FlowTriggerDelegationTest extends TestCase {

	/**
	 * The delegation for a session user and a delegation service verdict.
	 *
	 * @param string|null            $uid     The signed-in user, or null for none.
	 * @param DelegationVerdict|null $verdict The verdict, or null when the service cannot be built.
	 *
	 * @return FlowTriggerDelegation The delegation.
	 */
	private function delegation(?string $uid, ?DelegationVerdict $verdict=null): FlowTriggerDelegation {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		$service = $this->createMock(DelegationService::class);
		if ($verdict !== null) {
			$service->method('verdictFor')->willReturn($verdict);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($session, $service, $verdict): object {
				if ($id === IUserSession::class) {
					return $session;
				}

				if ($verdict === null) {
					throw new RuntimeException('not buildable');
				}

				return new DelegationVerdicts(delegation: $service);
			}
		);

		return new FlowTriggerDelegation(container: $container, logger: $this->createMock(LoggerInterface::class));
	}//end delegation()

	/**
	 * The saving user is the session's user, and null without one.
	 *
	 * @return void
	 */
	public function testTheSavingUserComesFromTheSession(): void {
		$this->assertSame('alice', $this->delegation(uid: 'alice')->savedBy());
		$this->assertNull($this->delegation(uid: null)->savedBy());
	}//end testTheSavingUserComesFromTheSession()

	/**
	 * Naming yourself is no delegation, and a forged stamp is stripped.
	 *
	 * @return void
	 */
	public function testNamingYourselfStripsAForgedStamp(): void {
		$config = ['runAs' => 'alice', FlowTriggerValidator::CONFIG_DECLARED_BY => 'mallory'];

		$this->assertSame(['runAs' => 'alice'], $this->delegation(uid: 'alice')->stamp(config: $config, savedBy: 'alice'));
	}//end testNamingYourselfStripsAForgedStamp()

	/**
	 * A permitted delegation is stamped with the saver.
	 *
	 * @return void
	 */
	public function testAPermittedDelegationIsStampedWithTheSaver(): void {
		$verdict = DelegationVerdict::granted($this->createMock(DelegationGrant::class));
		$stamped = $this->delegation(uid: 'alice', verdict: $verdict)->stamp(config: ['runAs' => 'bob'], savedBy: 'alice');

		$this->assertSame('alice', $stamped[FlowTriggerValidator::CONFIG_DECLARED_BY]);
	}//end testAPermittedDelegationIsStampedWithTheSaver()

	/**
	 * A refused delegation throws with the reason in the message.
	 *
	 * @return void
	 */
	public function testARefusedDelegationNamesItsReason(): void {
		$verdict = DelegationVerdict::refused(DelegationVerdict::REASON_NONE, 'Ask bob for a grant.');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The schedule trigger names "bob", but "alice" may not act as them (none). Ask bob for a grant.');
		$this->delegation(uid: 'alice', verdict: $verdict)->stamp(config: ['runAs' => 'bob'], savedBy: 'alice');
	}//end testARefusedDelegationNamesItsReason()

	/**
	 * A delegation service that cannot be built refuses the delegation.
	 *
	 * @return void
	 */
	public function testAnUnavailableDelegationServiceFailsClosed(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('the delegation store is unavailable');
		$this->delegation(uid: 'alice')->stamp(config: ['runAs' => 'bob'], savedBy: 'alice');
	}//end testAnUnavailableDelegationServiceFailsClosed()
}//end class

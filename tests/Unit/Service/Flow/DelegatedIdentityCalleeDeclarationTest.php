<?php

/**
 * A step's declared identity is never adopted without a grant for it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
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
 * @spec openspec/specs/delegated-identity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictsInterface;
use OCA\OpenRegister\Service\Delegation\DelegationVerdicts;
use OCA\OpenRegister\Service\Delegation\DelegationRefused;
use OCA\OpenRegister\Service\Delegation\DelegationRequest;
use OCA\OpenRegister\Service\Delegation\DelegationService;
use OCA\OpenRegister\Service\Delegation\DelegationVerdict;
use OCA\OpenRegister\Service\Flow\DelegatedRun;
use OCA\OpenRegister\Service\Flow\FlowDelegationCheck;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Scenario: a callee's declared identity does not override its caller's.
 */
class DelegatedIdentityCalleeDeclarationTest extends TestCase {

	/**
	 * The requests the delegation service was asked about.
	 *
	 * @var array<int, DelegationRequest>
	 */
	private array $asked = [];

	/**
	 * A check whose delegation service answers the given verdict.
	 *
	 * @param DelegationVerdict $verdict The answer.
	 *
	 * @return FlowDelegationCheck The check under test.
	 */
	private function check(DelegationVerdict $verdict): FlowDelegationCheck {
		$this->asked = [];
		$delegation = $this->createMock(DelegationService::class);
		$delegation->method('verdictFor')->willReturnCallback(
			function (DelegationRequest $request) use ($verdict): DelegationVerdict {
				$this->asked[] = $request;
				return $verdict;
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($delegation): object {
				if ($id === DelegationVerdictsInterface::class) {
					return new DelegationVerdicts(delegation: $delegation);
				}

				throw new RuntimeException('not available: ' . $id);
			}
		);

		return new FlowDelegationCheck($container, new NullLogger());
	}

	/**
	 * A step declaring another identity is refused when the caller holds no grant for it.
	 *
	 * @return void
	 */
	public function testADeclaredIdentityWithoutAGrantIsNotAdopted(): void {
		$check = $this->check(DelegationVerdict::refused(DelegationVerdict::REASON_NONE, 'alice holds no grant to act as carol.'));
		$run = new DelegatedRun(flowId: 'flow-1', trigger: 'schedule', declaredBy: 'alice', runAs: 'carol');

		try {
			$check->verify(run: $run);
			$this->fail('an ungranted declared identity must be refused');
		} catch (DelegationRefused $e) {
			$this->assertSame(DelegationVerdict::REASON_NONE, $e->getVerdict()->reason);
		}

		$this->assertCount(1, $this->asked);
		$this->assertSame('alice', $this->asked[0]->principal, 'the caller is the one asked about');
		$this->assertSame('carol', $this->asked[0]->actingAs);
	}

	/**
	 * A grant outside the requested scope does not stand in for the declared identity.
	 *
	 * @return void
	 */
	public function testAGrantOutsideTheScopeDoesNotAdoptTheIdentity(): void {
		$check = $this->check(DelegationVerdict::refused(DelegationVerdict::REASON_OUT_OF_SCOPE, 'the grant does not cover this scope.'));

		$this->expectException(DelegationRefused::class);
		$check->verify(run: new DelegatedRun(flowId: 'flow-1', trigger: 'schedule', declaredBy: 'alice', runAs: 'carol'));
	}

	/**
	 * A run naming its own author asserts no delegation, so nothing is adopted or asked.
	 *
	 * @return void
	 */
	public function testACallerNamingItselfAsksNothing(): void {
		$check = $this->check(DelegationVerdict::refused(DelegationVerdict::REASON_NONE, 'never reached.'));

		$this->assertNull($check->verify(run: new DelegatedRun(flowId: 'flow-1', trigger: 'schedule', declaredBy: 'alice', runAs: 'alice')));
		$this->assertSame([], $this->asked);
	}
}//end class

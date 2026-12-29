<?php

/**
 * Standing grants reach the admin audit and a warning line.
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

use OCA\OpenRegister\Db\DelegationGrant;
use OCA\OpenRegister\Service\Delegation\StandingGrantAudit;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The audit of a standing grant names the grant, the event, both parties and the granting admin.
 */
class StandingGrantAuditTest extends TestCase {

	/**
	 * Creating a standing grant dispatches the admin audit event and logs at warning.
	 *
	 * @return void
	 */
	public function testAStandingGrantIsAuditedAndLoggedAtWarning(): void {
		$grant = new DelegationGrant();
		$grant->setUuid('g-1');
		$grant->setPrincipal('cluade');
		$grant->setActingAs('integriq-sync');
		$grant->setGrantedBy('cluade');

		$events = $this->createMock(IEventDispatcher::class);
		$events->expects($this->once())->method('dispatchTyped')->with(
			$this->callback(
				static fn ($event): bool => $event instanceof CriticalActionPerformedEvent
					&& array_values($event->getParameters()) === ['g-1', 'created by cluade', 'cluade', 'integriq-sync', 'cluade']
			)
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		(new StandingGrantAudit($events, $logger))->record($grant, 'created by cluade');
	}//end testAStandingGrantIsAuditedAndLoggedAtWarning()
}//end class

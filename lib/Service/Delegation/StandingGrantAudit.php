<?php

/**
 * Writes standing grants to the administrative audit log.
 *
 * A standing grant lets somebody act as a service account with no consent and no
 * end date, which is exactly what an access review needs to find later. So its
 * creation and withdrawal go to Nextcloud's admin audit and are logged at warning,
 * the level a default installation keeps.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Delegation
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

namespace OCA\OpenRegister\Service\Delegation;

use OCA\OpenRegister\Db\DelegationGrant;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use Psr\Log\LoggerInterface;

/**
 * The audit trail of standing grants.
 *
 * @spec openspec/changes/standing-service-account-grants/specs/delegation-grants/spec.md
 */
class StandingGrantAudit {

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $events Carries the admin audit event.
	 * @param LoggerInterface  $logger Keeps the warning line.
	 */
	public function __construct(
		private readonly IEventDispatcher $events,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record that a standing grant was created or revoked, and by whom.
	 *
	 * @param DelegationGrant $grant The standing grant.
	 * @param string          $event What happened, followed by who did it: for example "created by cluade".
	 *
	 * @return void
	 *
	 * @spec openspec/changes/standing-service-account-grants/specs/delegation-grants/spec.md
	 */
	public function record(DelegationGrant $grant, string $event): void {
		$facts = self::facts(grant: $grant, event: $event);
		$this->events->dispatchTyped(
			new CriticalActionPerformedEvent('Standing delegation grant %s %s: "%s" may act as "%s", granted by "%s"', $facts)
		);
		$this->logger->warning(message: '[StandingGrantAudit] Standing grant ' . $event, context: $facts);
	}//end record()

	/**
	 * The audit facts, in the order the audit message names them.
	 *
	 * @param DelegationGrant $grant The standing grant.
	 * @param string          $event What happened and by whom.
	 *
	 * @return array<string, string> The facts.
	 */
	private static function facts(DelegationGrant $grant, string $event): array {
		return [
			'grant' => (string)$grant->getUuid(),
			'event' => $event,
			'principal' => (string)$grant->getPrincipal(),
			'actingAs' => (string)$grant->getActingAs(),
			'grantedBy' => (string)$grant->getGrantedBy(),
		];
	}//end facts()
}//end class

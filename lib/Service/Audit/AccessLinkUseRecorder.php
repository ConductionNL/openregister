<?php

/**
 * Writes the uses of access links to the audit trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Db\AuditTrail\NamedActor;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions;
use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkUseRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\EventRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\UsedAccessLink;
use OCA\OpenRegister\Service\Sharing\AccessLinkUse;

/**
 * One hash-chained object entry per link use, naming the link as the actor.
 *
 * The entry carries the caller's context plus what the link is: its uuid, its declared
 * capabilities, its subject and the address it was used from. The link's own keys win
 * over the caller's, so a caller cannot rename the subject on the trail.
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
 */
final class AccessLinkUseRecorder implements AccessLinkUseRecorderInterface {

	/**
	 * Constructor.
	 *
	 * @param EventRecorderInterface $auditTrail The trail, which owns the hash chain.
	 */
	public function __construct(
		private readonly EventRecorderInterface $auditTrail,
	) {
	}//end __construct()

	/**
	 * Write the entry for one use; a use without an object writes nothing, a failed write is thrown.
	 *
	 * @param UsedAccessLink $link The link that acted.
	 * @param AccessLinkUse  $use  What it did, to which object, from which address, with what context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
	 */
	#[\Override]
	public function recordLinkUse(UsedAccessLink $link, AccessLinkUse $use): void {
		if ($use->object === null) {
			return;
		}

		$this->auditTrail->recordObjectEvent(
			event: new ObjectAuditEvent(
				object: $use->object,
				action: $use->act,
				context: self::contextOf(link: $link, use: $use),
				options: new ObjectAuditEventOptions(actor: new NamedActor(id: $link->principalId, name: $link->principalName), ipAddress: $use->ipAddress)
			)
		);
	}//end recordLinkUse()

	/**
	 * The use's own context, with the link that was used and the address it came from.
	 *
	 * @param UsedAccessLink $link The link that was used.
	 * @param AccessLinkUse  $use  The use.
	 *
	 * @return array<string, mixed> The audit context.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
	 */
	private static function contextOf(UsedAccessLink $link, AccessLinkUse $use): array {
		return array_merge(
			$use->context,
			[
				'accessLink' => $link->uuid,
				'capabilities' => $link->capabilities,
				'subjectType' => $link->subjectType,
				'subjectId' => $link->subjectId,
				'ipAddress' => $use->ipAddress,
			]
		);
	}//end contextOf()
}//end class

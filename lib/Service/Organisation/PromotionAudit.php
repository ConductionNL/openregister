<?php

/**
 * OpenRegister PromotionAudit
 *
 * The audit entries a promotion writes into the organisation it came from and the
 * one it landed in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/environment-otap/spec.md#requirement-configuration-promotion-must-transfer-settings-between-otap-environments
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Organisation;

use DateTimeImmutable;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditActor;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditChange;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCP\IUserSession;
use Symfony\Component\Uid\Uuid;

/**
 * Writes one promotion into both organisations' audit trail, as the user who
 * promoted (or "system" without one). A failed write throws; PromotionService
 * logs it, because the set has been stored by then.
 *
 * @spec openspec/specs/environment-otap/spec.md#requirement-configuration-promotion-must-transfer-settings-between-otap-environments
 */
class PromotionAudit {

	/**
	 * The audit action written in both organisations.
	 *
	 * @var string
	 */
	public const ACTION_PROMOTED = 'organisation.configuration_promoted';

	/**
	 * Constructor.
	 *
	 * @param AuditEntryWriterInterface $auditEntries The audit trail.
	 * @param IUserSession              $userSession  Who promotes.
	 */
	public function __construct(
		private readonly AuditEntryWriterInterface $auditEntries,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Write the promotion into the source's and the target's audit trail.
	 *
	 * @param Organisation         $source The organisation promoted from.
	 * @param Organisation         $target The organisation promoted to.
	 * @param array<string, mixed> $result The promotion result.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/environment-otap/spec.md#requirement-configuration-promotion-must-transfer-settings-between-otap-environments
	 */
	public function record(Organisation $source, Organisation $target, array $result): void {
		$changed = self::promotionChange(result: $result);

		$this->auditEntries->writeAuditEntries(
			entries: [
				$this->entryFor(organisation: $source, changed: $changed),
				$this->entryFor(organisation: $target, changed: $changed),
			]
		);
	}//end record()

	/**
	 * The audit change of a promotion: what moved from where to where.
	 *
	 * @param array<string, mixed> $result The promotion result.
	 *
	 * @return array<string, array{old: null, new: array<string, mixed>}> The change.
	 */
	private static function promotionChange(array $result): array {
		return [
			'promotion' => [
				'old' => null,
				'new' => [
					'source' => $result['source'],
					'target' => $result['target'],
					'set' => ($result['set']['uuid'] ?? null),
					'components' => $result['components'],
				],
			],
		];
	}//end promotionChange()

	/**
	 * The audit entry of the promotion in one organisation.
	 *
	 * @param Organisation         $organisation The organisation.
	 * @param array<string, mixed> $changed      What the promotion did.
	 *
	 * @return AuditEntry The entry.
	 */
	private function entryFor(Organisation $organisation, array $changed): AuditEntry {
		$user = $this->userSession->getUser();

		return new AuditEntry(
			uuid: Uuid::v4()->toRfc4122(),
			change: new AuditChange(action: self::ACTION_PROMOTED, changed: $changed, created: new DateTimeImmutable(), objectUuid: $organisation->getUuid()),
			actor: new AuditActor(
				user: ($user?->getUID() ?? 'system'),
				userName: ($user?->getDisplayName() ?? 'System'),
				organisationId: $organisation->getUuid(),
			),
		);
	}//end entryFor()
}//end class

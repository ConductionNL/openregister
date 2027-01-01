<?php

/**
 * The audit trail's answers about the settings it watches, for the settings pages.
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
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Kernel\Contracts\Compliance\AuditSettingsInterface;
use OCP\IAppConfig;

/**
 * One port over the announcer, the setting registry and the read-event visibility.
 *
 * Delegates without changing anything: the snapshot and the announcement are
 * the announcer's, secrets and labels the registry's, and the read-event groups
 * are parsed by the same helper the visibility check reads them with.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
class AuditSettings implements AuditSettingsInterface {

	/**
	 * Constructor.
	 *
	 * @param SecuritySettingAnnouncer $announcer Snapshots and announces the security-relevant settings.
	 * @param SecuritySettingRegistry  $registry  Knows which settings are secret and how they are labelled.
	 */
	public function __construct(
		private readonly SecuritySettingAnnouncer $announcer,
		private readonly SecuritySettingRegistry $registry,
	) {
	}//end __construct()

	/**
	 * The current value of every security-relevant setting, keyed by path; empty when unreadable.
	 *
	 * @return array<string, mixed> The values.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function snapshot(): array {
		return $this->announcer->snapshot();
	}//end snapshot()

	/**
	 * Tell the administrators about every security-relevant setting that changed.
	 *
	 * @param array<string, mixed> $before The snapshot before the save.
	 * @param array<string, mixed> $after  The snapshot after the save.
	 *
	 * @return integer The number of notifications sent.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function announce(array $before, array $after): int {
		return $this->announcer->announce(before: $before, after: $after);
	}//end announce()

	/**
	 * Whether a setting's value is a secret, announced as changed but never quoted.
	 *
	 * @param string $path The setting path.
	 *
	 * @return boolean True for a secret.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function isSecret(string $path): bool {
		return $this->registry->isSecret(path: $path);
	}//end isSecret()

	/**
	 * The human label of a setting, or its path when it has none.
	 *
	 * @param string $path The setting path.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function label(string $path): string {
		return $this->registry->label(path: $path);
	}//end label()

	/**
	 * The groups allowed to see read events, from the stored JSON list.
	 *
	 * @param string $raw The stored value.
	 *
	 * @return array<int, string> The non-empty group ids.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	#[\Override]
	public function readEventGroups(string $raw): array {
		return (new StoredGroupIds())->parse(raw: $raw);
	}//end readEventGroups()

	/**
	 * The domain retention floor and its recorded reason.
	 *
	 * @param IAppConfig $appConfig Where the floor is stored.
	 *
	 * @return array{period: string, reason: string}
	 *
	 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
	 */
	#[\Override]
	public function domainFloor(IAppConfig $appConfig): array {
		$floor = new DomainRetentionFloor(appConfig: $appConfig);

		return ['period' => $floor->period(), 'reason' => $floor->reason()];
	}//end domainFloor()

	/**
	 * Refuse a domain retention floor that cannot be stored.
	 *
	 * @param string $period The floor, an ISO 8601 duration.
	 * @param string $reason Why the floor is lowered.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
	 */
	#[\Override]
	public function assertDomainFloorAllowed(string $period, string $reason): void {
		(new DomainRetentionFloor())->assertAllowed(period: $period, reason: $reason);
	}//end assertDomainFloorAllowed()

	/**
	 * Store a domain retention floor with its reason.
	 *
	 * @param IAppConfig $appConfig Where the floor is stored.
	 * @param string     $period    The floor, an ISO 8601 duration.
	 * @param string     $reason    Why the floor is lowered.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
	 */
	#[\Override]
	public function storeDomainFloor(IAppConfig $appConfig, string $period, string $reason): void {
		(new DomainRetentionFloor(appConfig: $appConfig))->store(period: $period, reason: $reason);
	}//end storeDomainFloor()
}//end class

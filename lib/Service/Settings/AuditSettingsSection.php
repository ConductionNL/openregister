<?php

/**
 * OpenRegister audit settings section
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AdministrativeRetentionPeriod;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AuditSettingsInterface;
use OCP\IAppConfig;

/**
 * The `audit` block of the settings: which groups see read entries, and how
 * long administrative audit rows are kept.
 *
 * Reads the stored block, validates a submitted retention period before
 * anything is written, and stores what a save carries.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-read-entries-are-shown-only-to-the-groups-named-for-them
 */
final class AuditSettingsSection {
	/**
	 * The domain retention floor shown when no audit module is wired (the audit module's own default).
	 *
	 * @var string
	 */
	private const DEFAULT_FLOOR = 'P10Y';

	/**
	 * Build the section over the app config.
	 *
	 * @param IAppConfig $appConfig Configuration service.
	 * @param AuditSettingsInterface|null $auditSettings Reads the read-event groups; null when no audit module is wired.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-read-entries-are-shown-only-to-the-groups-named-for-them
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ?AuditSettingsInterface $auditSettings = null,
	) {
	}//end __construct()

	/**
	 * The stored audit block.
	 *
	 * @return array{readEventsVisibleTo: array<int, string>, administrativeRetention: string,
	 *               domainRetentionFloor: string, domainRetentionFloorReason: string}
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-one-trail-separates-administrative-from-domain-history-req-hsa-011
	 */
	public function read(): array {
		$floor = $this->auditSettings?->domainFloor(appConfig: $this->appConfig)
			?? ['period' => self::DEFAULT_FLOOR, 'reason' => ''];

		return [
			'readEventsVisibleTo' => $this->auditSettings?->readEventGroups(
				raw: $this->appConfig->getValueString(AppIdentity::APP_ID, AuditSettingsInterface::READ_EVENTS_VISIBLE_TO_KEY, '[]')
			) ?? [],
			// REQ-HSA-011: how long administrative audit rows are kept.
			'administrativeRetention' => (new AdministrativeRetentionPeriod(appConfig: $this->appConfig))->period(),
			// The shortest time a domain audit row is kept, and why it is below ten years when it is.
			'domainRetentionFloor'       => $floor['period'],
			'domainRetentionFloorReason' => $floor['reason'],
		];
	}//end read()

	/**
	 * The administrative audit retention a save carries, validated; null when it carries none.
	 *
	 * @param mixed $audit The submitted `audit` block.
	 *
	 * @return string|null The ISO 8601 duration to store.
	 *
	 * @throws \InvalidArgumentException When the period is not text or not an ISO 8601 duration.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-one-trail-separates-administrative-from-domain-history-req-hsa-011
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministrativeRetentionPeriod is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function submittedRetention($audit): ?string {
		$submitted = self::retentionField(audit: $audit);
		if ($submitted === null) {
			return null;
		}

		if (is_string($submitted) === false) {
			throw new InvalidArgumentException('The administrative audit retention must be an ISO 8601 duration such as P10Y.');
		}

		$period = trim($submitted);
		AdministrativeRetentionPeriod::interval(period: $period);

		return $period;
	}//end submittedRetention()

	/**
	 * The submitted `administrativeRetention` value, or null when the audit section or the key is absent.
	 *
	 * @param mixed $audit The submitted `audit` section.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-one-trail-separates-administrative-from-domain-history-req-hsa-011
	 */
	private static function retentionField(mixed $audit): mixed {
		if (is_array($audit) === false) {
			return null;
		}

		return ($audit['administrativeRetention'] ?? null);
	}//end retentionField()

	/**
	 * Store a validated administrative retention period; null stores nothing.
	 *
	 * @param string|null $period The period submittedRetention() returned.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-one-trail-separates-administrative-from-domain-history-req-hsa-011
	 */
	public function storeRetention(?string $period): void {
		if ($period !== null) {
			(new AdministrativeRetentionPeriod(appConfig: $this->appConfig))->store(period: $period);
		}
	}//end storeRetention()

	/**
	 * The domain retention floor a save carries, validated; null when it carries none.
	 *
	 * A floor below the default needs a reason, which a save may carry in `domainRetentionFloorReason`;
	 * nothing is written here, so a refused floor leaves the whole save unstored.
	 *
	 * @param mixed $audit The submitted `audit` block.
	 *
	 * @return array{period: string, reason: string}|null The floor and its reason to store.
	 *
	 * @throws \InvalidArgumentException When the floor is not text or a duration, or is below the default without a reason.
	 *
	 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
	 */
	public function submittedFloor($audit): ?array {
		$period = self::submittedText(audit: $audit, key: 'domainRetentionFloor');
		$reason = trim((string)self::submittedText(audit: $audit, key: 'domainRetentionFloorReason'));
		if ($period === null || $this->auditSettings === null) {
			return null;
		}

		$this->auditSettings->assertDomainFloorAllowed(period: trim($period), reason: $reason);

		return ['period' => trim($period), 'reason' => $reason];
	}//end submittedFloor()

	/**
	 * The submitted text of one `audit` key, or null when the block or the key is absent.
	 *
	 * @param mixed  $audit The submitted `audit` block.
	 * @param string $key   The key.
	 *
	 * @return string|null
	 *
	 * @throws \InvalidArgumentException When the key carries something other than text.
	 */
	private static function submittedText(mixed $audit, string $key): ?string {
		if (is_array($audit) === false) {
			return null;
		}

		$value = ($audit[$key] ?? null);
		if ($value !== null && is_string($value) === false) {
			throw new InvalidArgumentException('The domain retention floor and its reason must be text; the floor is an ISO 8601 duration such as P10Y.');
		}

		return $value;
	}//end submittedText()

	/**
	 * Validate everything a save carries for the audit block before anything is written.
	 *
	 * @param mixed $audit The submitted `audit` block.
	 *
	 * @return array{retention: string|null, floor: array{period: string, reason: string}|null}
	 *
	 * @throws \InvalidArgumentException When the retention or the floor is refused.
	 *
	 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
	 */
	public function checked($audit): array {
		return ['retention' => $this->submittedRetention(audit: $audit), 'floor' => $this->submittedFloor(audit: $audit)];
	}//end checked()

	/**
	 * Store what checked() returned: the retention and the floor with its reason.
	 *
	 * @param array{retention: string|null, floor: array{period: string, reason: string}|null} $checked The validated values.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
	 */
	public function storeChecked(array $checked): void {
		$this->storeRetention(period: $checked['retention']);
		$this->storeFloor(floor: $checked['floor']);
	}//end storeChecked()

	/**
	 * Store a validated domain retention floor with its reason; null stores nothing.
	 *
	 * @param array{period: string, reason: string}|null $floor What submittedFloor() returned.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
	 */
	public function storeFloor(?array $floor): void {
		if ($floor !== null && $this->auditSettings !== null) {
			$this->auditSettings->storeDomainFloor(appConfig: $this->appConfig, period: $floor['period'], reason: $floor['reason']);
		}
	}//end storeFloor()

	/**
	 * Store which groups see who read a record, as a JSON list of group ids.
	 *
	 * Only a submitted list is written: an `audit` block without one leaves the
	 * stored value as it is, so a save that does not concern it cannot widen or
	 * narrow it. Blank and non-text entries are dropped and each group is kept
	 * once; an empty list means only administrators see read entries.
	 *
	 * @param mixed $audit The submitted `audit` block.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-read-entries-are-shown-only-to-the-groups-named-for-them
	 */
	public function storeReadEventGroups($audit): void {
		if (is_array($audit) === false || is_array($audit['readEventsVisibleTo'] ?? null) === false) {
			return;
		}

		$groups = self::groupNames(values: $audit['readEventsVisibleTo']);

		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			AuditSettingsInterface::READ_EVENTS_VISIBLE_TO_KEY,
			(string)json_encode(array_values(array_unique($groups)))
		);
	}//end storeReadEventGroups()

	/**
	 * The non-empty group names in a list, trimmed.
	 *
	 * @param array<int|string, mixed> $values The submitted values.
	 *
	 * @return array<int, string>
	 */
	private static function groupNames(array $values): array {
		$groups = [];
		foreach ($values as $group) {
			if (is_string($group) === true && trim($group) !== '') {
				$groups[] = trim($group);
			}
		}

		return $groups;
	}//end groupNames()
}//end class

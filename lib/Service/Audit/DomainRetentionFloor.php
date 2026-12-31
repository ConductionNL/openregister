<?php

/**
 * DomainRetentionFloor - the shortest time a domain audit row is kept
 *
 * The audit-trail-immutable spec asks for every audit entry to be kept at
 * least ten years. The floor is the setting `audit.domainRetentionFloor`, an
 * ISO 8601 duration, `P10Y` by default. An administrator with a privacy reason
 * can lower it, and the reason is stored beside it so the choice can be
 * explained later. The floor never shortens a longer period, and never turns
 * an indefinite row into a finite one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AdministrativeRetentionInterval;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads and stores the minimum lifetime of domain audit rows.
 *
 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
 */
final class DomainRetentionFloor {

	/**
	 * The setting: an ISO 8601 duration.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'audit.domainRetentionFloor';

	/**
	 * The recorded reason for a floor below the default.
	 *
	 * @var string
	 */
	public const REASON_KEY = 'audit.domainRetentionFloorReason';

	/**
	 * The floor when nothing, or nothing usable, is stored.
	 *
	 * @var string
	 */
	public const DEFAULT_PERIOD = 'P10Y';

	/**
	 * Where the floor is stored; null means the default always applies.
	 *
	 * @var IAppConfig|null
	 */
	private ?IAppConfig $appConfig;

	/**
	 * Where an ignored stored value is noted; null means nothing is logged.
	 *
	 * @var LoggerInterface|null
	 */
	private ?LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig|null      $appConfig Where the floor is stored; without it the default applies.
	 * @param LoggerInterface|null $logger    Notes a stored floor that is ignored because it cannot be parsed.
	 */
	public function __construct(?IAppConfig $appConfig=null, ?LoggerInterface $logger=null) {
		$this->appConfig = $appConfig;
		$this->logger    = $logger;
	}//end __construct()

	/**
	 * The configured floor; the default when none, or an unparsable one, is stored.
	 *
	 * @return string An ISO 8601 duration.
	 *
	 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
	 */
	public function period(): string {
		return $this->stored() ?? self::DEFAULT_PERIOD;
	}//end period()

	/**
	 * The stored floor when it is a usable duration, else null.
	 *
	 * @return string|null
	 */
	private function stored(): ?string {
		$value = $this->appConfig?->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, '');
		if ($value === null || trim($value) === '') {
			return null;
		}

		try {
			AdministrativeRetentionInterval::of(period: trim($value));
		} catch (Throwable) {
			$this->logger?->debug(
				'[DomainRetentionFloor] The stored floor is not an ISO 8601 duration, so the default applies',
				['key' => self::CONFIG_KEY]
			);
			return null;
		}

		return trim($value);
	}//end stored()

	/**
	 * The recorded reason for a floor below the default; empty when there is none.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
	 */
	public function reason(): string {
		return trim((string)$this->appConfig?->getValueString(AppIdentity::APP_ID, self::REASON_KEY, ''));
	}//end reason()

	/**
	 * Refuse a floor that cannot be stored: not a duration, or below the default without a reason.
	 *
	 * Nothing is written here, so a caller can check a save before it stores anything.
	 *
	 * @param string $period The floor, e.g. `P10Y`.
	 * @param string $reason Why the floor is lowered.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the period cannot be parsed, or is lowered without a reason.
	 *
	 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
	 */
	public static function assertAllowed(string $period, string $reason=''): void {
		if (self::isBelowDefault(period: trim($period)) === true && trim($reason) === '') {
			throw new InvalidArgumentException('A retention floor below ' . self::DEFAULT_PERIOD . ' needs a reason');
		}
	}//end assertAllowed()

	/**
	 * The configured floor as an interval.
	 *
	 * @return DateInterval
	 *
	 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
	 */
	public function interval(): DateInterval {
		return AdministrativeRetentionInterval::of(period: $this->period());
	}//end interval()

	/**
	 * Store a floor; one shorter than the default needs a reason, which is stored with it.
	 *
	 * @param string $period The floor, e.g. `P10Y`.
	 * @param string $reason Why the floor is lowered; ignored for a floor at or above the default.
	 *
	 * @return string The stored floor.
	 *
	 * @throws InvalidArgumentException When the period cannot be parsed, or is lowered without a reason.
	 *
	 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
	 */
	public function store(string $period, string $reason=''): string {
		$period = trim($period);
		$reason = trim($reason);
		self::assertAllowed(period: $period, reason: $reason);
		$lowered = self::isBelowDefault(period: $period);

		// The period goes first, so a failed second write cannot leave a reason for a floor that was not stored.
		$this->appConfig?->setValueString(AppIdentity::APP_ID, self::CONFIG_KEY, $period);
		$this->appConfig?->setValueString(AppIdentity::APP_ID, self::REASON_KEY, $this->reasonToKeep(lowered: $lowered, reason: $reason));

		return $period;
	}//end store()

	/**
	 * Whether a period is shorter than the default floor.
	 *
	 * @param string $period An ISO 8601 duration.
	 *
	 * @return bool
	 *
	 * @throws InvalidArgumentException When the period cannot be parsed.
	 */
	private static function isBelowDefault(string $period): bool {
		$base = new DateTimeImmutable('2000-01-01T00:00:00+00:00');

		return $base->add(AdministrativeRetentionInterval::of(period: $period))
			< $base->add(AdministrativeRetentionInterval::of(period: self::DEFAULT_PERIOD));
	}//end isBelowDefault()

	/**
	 * The reason worth storing: only a lowered floor keeps one.
	 *
	 * @param bool   $lowered Whether the floor is below the default.
	 * @param string $reason  The reason given.
	 *
	 * @return string
	 */
	private function reasonToKeep(bool $lowered, string $reason): string {
		if ($lowered === true) {
			return $reason;
		}

		return '';
	}//end reasonToKeep()
}//end class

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
	 * Constructor.
	 *
	 * @param IAppConfig|null $appConfig Where the floor is stored; without it the default applies.
	 */
	public function __construct(
		private readonly ?IAppConfig $appConfig = null,
	) {
	}//end __construct()

	/**
	 * The configured floor; the default when none, or an unparsable one, is stored.
	 *
	 * @return string An ISO 8601 duration.
	 *
	 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
	 */
	public function period(): string {
		if ($this->appConfig === null) {
			return self::DEFAULT_PERIOD;
		}

		try {
			$stored = trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, self::DEFAULT_PERIOD));
			AdministrativeRetentionInterval::of(period: $stored);
			return $stored;
		} catch (Throwable) {
			return self::DEFAULT_PERIOD;
		}
	}//end period()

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
		$interval = AdministrativeRetentionInterval::of(period: $period);
		$default  = AdministrativeRetentionInterval::of(period: self::DEFAULT_PERIOD);

		$base = new DateTimeImmutable('2000-01-01T00:00:00+00:00');
		$lowered = $base->add($interval) < $base->add($default);
		if ($lowered === true && $reason === '') {
			throw new InvalidArgumentException('A retention floor below ' . self::DEFAULT_PERIOD . ' needs a reason');
		}

		// The period goes first, so a failed second write cannot leave a reason for a floor that was not stored.
		$this->appConfig?->setValueString(AppIdentity::APP_ID, self::CONFIG_KEY, $period);
		$kept = '';
		if ($lowered === true) {
			$kept = $reason;
		}

		$this->appConfig?->setValueString(AppIdentity::APP_ID, self::REASON_KEY, $kept);

		return $period;
	}//end store()
}//end class

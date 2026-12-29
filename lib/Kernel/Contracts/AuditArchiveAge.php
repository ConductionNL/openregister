<?php

/**
 * The setting `audit.archiveAfter`: how old an audit row is before it moves to the archive
 *
 * An ISO 8601 duration with a length, such as `P2Y`. Empty means archiving is off,
 * which is also the default. It sits next to AdministrativeRetentionPeriod so the
 * settings handler can read and validate it without reaching into the audit services.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;
use OCP\IAppConfig;
use Throwable;

/**
 * Reads, validates and stores the age after which audit rows are archived.
 */
class AuditArchiveAge {

	public const CONFIG_KEY = 'audit.archiveAfter';

	private const REFUSAL = 'The audit archive age must be an ISO 8601 duration such as P2Y, or empty to switch archiving off.';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig|null $appConfig The app config; without it nothing is read or stored.
	 */
	public function __construct(
		private readonly ?IAppConfig $appConfig = null,
	) {
	}//end __construct()

	/**
	 * The stored age, or '' when archiving is off or the stored value is unreadable.
	 *
	 * @return string The ISO 8601 duration, or ''.
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	public function period(): string {
		$stored = trim((string)$this->appConfig?->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, ''));
		if ($stored === '' || self::interval(period: $stored) === null) {
			return '';
		}

		return $stored;
	}//end period()

	/**
	 * The age a settings save carries, validated: null when the `audit` block names none.
	 *
	 * @param mixed $audit The submitted `audit` block.
	 *
	 * @return string|null The duration to store, '' to switch archiving off, or null to leave it.
	 *
	 * @throws InvalidArgumentException When the value is not text, or not a duration with a length.
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	public function submitted(mixed $audit): ?string {
		$given = null;
		if (is_array($audit) === true) {
			$given = ($audit['archiveAfter'] ?? null);
		}

		if ($given === null) {
			return null;
		}

		return self::validated(given: $given);
	}//end submitted()

	/**
	 * A submitted age as text, refused unless empty or a duration with a length.
	 *
	 * @param mixed $given The submitted value.
	 *
	 * @return string The trimmed duration, '' for off.
	 *
	 * @throws InvalidArgumentException When the value is not text, or not a duration with a length.
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	private static function validated(mixed $given): string {
		if (is_string($given) === false) {
			throw new InvalidArgumentException(self::REFUSAL);
		}

		$period = trim($given);
		if ($period !== '' && self::interval(period: $period) === null) {
			throw new InvalidArgumentException(self::REFUSAL);
		}

		return $period;
	}//end validated()

	/**
	 * Store a validated age; '' switches archiving off.
	 *
	 * @param string $period The duration from submitted().
	 *
	 * @return void
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	public function store(string $period): void {
		$this->appConfig?->setValueString(AppIdentity::APP_ID, self::CONFIG_KEY, $period);
	}//end store()

	/**
	 * The duration as an interval, or null when it is not one or has no length.
	 *
	 * @param string $period The text.
	 *
	 * @return DateInterval|null
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	public static function interval(string $period): ?DateInterval {
		try {
			$interval = new DateInterval($period);
		} catch (Throwable) {
			return null;
		}

		$now = new DateTimeImmutable('@0');
		if ($now->add($interval) <= $now) {
			return null;
		}

		return $interval;
	}//end interval()
}//end class

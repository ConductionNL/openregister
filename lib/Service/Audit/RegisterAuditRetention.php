<?php

/**
 * RegisterAuditRetention - the audit retention a register asks for
 *
 * A register may set `auditRetention` in its configuration: an ISO 8601
 * duration, never less than ten years. Every finite expiry of an audit row in
 * that register is pushed out to at least the row's creation plus that period,
 * so the expiry purge cannot remove it earlier. A row kept indefinitely stays
 * so, and an expiry already later than the register's period is left as it is.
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
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-support-minimum-10-year-retention
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Throwable;

/**
 * Reads a register's audit retention and applies it as a floor to a resolved expiry.
 */
final class RegisterAuditRetention {

	/**
	 * The register configuration key holding the audit retention.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'auditRetention';

	/**
	 * The shortest audit retention a register may set.
	 *
	 * @var string
	 */
	public const MINIMUM = 'P10Y';

	/**
	 * The source token of an expiry the register's retention set.
	 *
	 * @var string
	 */
	public const SOURCE = 'register.auditRetention';

	/**
	 * The audit retention a register's configuration asks for, or null when it sets none.
	 *
	 * A value shorter than {@see self::MINIMUM}, or one that does not parse,
	 * counts as the minimum: a register that asks for a retention is never
	 * given a shorter one.
	 *
	 * @param array<string, mixed> $configuration The register's configuration.
	 *
	 * @return string|null The ISO 8601 duration, or null.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-support-minimum-10-year-retention
	 */
	public static function periodOf(array $configuration): ?string {
		$period = ($configuration[self::CONFIG_KEY] ?? null);
		if ($period === null || $period === '') {
			return null;
		}

		return self::atLeastMinimum(period: $period);
	}//end periodOf()

	/**
	 * A set period as a duration of at least {@see self::MINIMUM}.
	 *
	 * @param mixed $period The stored value.
	 *
	 * @return string The ISO 8601 duration.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-support-minimum-10-year-retention
	 */
	private static function atLeastMinimum(mixed $period): string {
		if (is_string($period) === false || self::isDuration(period: $period) === false) {
			return self::MINIMUM;
		}

		$reference = new DateTimeImmutable('@0');
		if ($reference->add(new DateInterval($period)) < $reference->add(new DateInterval(self::MINIMUM))) {
			return self::MINIMUM;
		}

		return $period;
	}//end atLeastMinimum()

	/**
	 * The earliest expiry a register's period allows for a row created at a moment, or null without a period.
	 *
	 * @param string|null       $period    The register's period, or null for none.
	 * @param DateTimeInterface $createdAt The audit row's creation instant.
	 *
	 * @return DateTimeImmutable|null
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-support-minimum-10-year-retention
	 */
	public static function floorOf(?string $period, DateTimeInterface $createdAt): ?DateTimeImmutable {
		if ($period === null) {
			return null;
		}

		return DateTimeImmutable::createFromInterface($createdAt)->add(new DateInterval($period));
	}//end floorOf()

	/**
	 * Push a finite expiry out to the register's floor.
	 *
	 * @param array{expires: DateTimeImmutable|null, source: string} $resolved The expiry and its source token.
	 * @param DateTimeImmutable|null                                  $floor    The earliest expiry the register allows, or null for none.
	 *
	 * @return array{expires: DateTimeImmutable|null, source: string} The expiry, no earlier than the register asks.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-support-minimum-10-year-retention
	 */
	public static function apply(array $resolved, ?DateTimeImmutable $floor): array {
		if ($floor === null || $resolved['expires'] === null || $resolved['expires'] >= $floor) {
			return $resolved;
		}

		return [
			'expires' => $floor,
			'source' => self::SOURCE,
		];
	}//end apply()

	/**
	 * Per register that sets a retention, the moment before which its rows may be purged.
	 *
	 * The purge reads this so a row written before the register's setting,
	 * whose stored expiry is earlier, is still kept for the register's period.
	 *
	 * @param array<int, array<string, mixed>> $registers Register rows: id and configuration as stored (JSON or array).
	 * @param DateTimeInterface                $now       The moment of the purge.
	 *
	 * @return array<int, DateTimeImmutable> Register id to the creation moment a row must be older than.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-support-minimum-10-year-retention
	 */
	public static function purgeCutoffs(array $registers, DateTimeInterface $now): array {
		$cutoffs = [];
		foreach ($registers as $register) {
			$period = self::periodOfRow(register: $register);
			if ($period !== null) {
				$cutoffs[(int)$register['id']] = DateTimeImmutable::createFromInterface($now)->sub(new DateInterval($period));
			}
		}

		return $cutoffs;
	}//end purgeCutoffs()

	/**
	 * The period of one stored register row, or null when it has no id or sets none.
	 *
	 * @param array<string, mixed> $register The row: id and configuration as stored.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-support-minimum-10-year-retention
	 */
	private static function periodOfRow(array $register): ?string {
		$configuration = ($register['configuration'] ?? null);
		if (is_string($configuration) === true) {
			$configuration = json_decode($configuration, true);
		}

		if (isset($register['id']) === false || is_array($configuration) === false) {
			return null;
		}

		return self::periodOf(configuration: $configuration);
	}//end periodOfRow()

	/**
	 * Whether a string is an ISO 8601 duration PHP can parse.
	 *
	 * @param string $period The candidate.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-support-minimum-10-year-retention
	 */
	private static function isDuration(string $period): bool {
		try {
			new DateInterval($period);
		} catch (Throwable) {
			return false;
		}

		return true;
	}//end isDuration()
}//end class

<?php

/**
 * Reversible bars on a principal: no further interaction, everything already written stays.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hardening
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Hardening;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\PrincipalBarReaderInterface;
use OCP\IAppConfig;

/**
 * Holds the administered bars, one per account, each with a reason.
 *
 * A bar stops further writes by that account (PrincipalBarMiddleware). It
 * deletes nothing and rewrites no attribution, so what the account already
 * wrote stays readable and attributed (D-6). Lifting the bar restores the
 * account as it was. Both acts are written to the audit trail.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
class PrincipalBars implements PrincipalBarReaderInterface {

	/**
	 * The app configuration key holding the bars.
	 */
	public const CONFIG_KEY = 'hardening_principal_bars';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig           $appConfig Stores the bars.
	 * @param HardeningAuditWriter $audit     Records a bar and its lifting.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly HardeningAuditWriter $audit,
	) {
	}//end __construct()

	/**
	 * Every bar in force, by account.
	 *
	 * @return array<string, array{reason: string, barredBy: string, barredAt: string}> The bars.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function all(): array {
		$stored = json_decode($this->appConfig->getValueString('openregister', self::CONFIG_KEY, '{}'), true);
		if (is_array($stored) === false) {
			return [];
		}

		return array_filter(
			$stored,
			static fn (mixed $bar, mixed $uid): bool => is_string($uid) === true && is_array($bar) === true && is_string($bar['reason'] ?? null) === true,
			ARRAY_FILTER_USE_BOTH
		);
	}//end all()

	/**
	 * The bar on an account, or null when it is not barred.
	 *
	 * @param string $userId The account.
	 *
	 * @return array{reason: string, barredBy: string, barredAt: string}|null The bar.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	#[\Override]
	public function barOf(string $userId): ?array {
		return ($this->all()[$userId] ?? null);
	}//end barOf()

	/**
	 * Bar an account, with a reason.
	 *
	 * @param string $userId   The account to bar.
	 * @param string $reason   Why, shown to the account and kept on the trail.
	 * @param string $barredBy The administrator making the bar.
	 *
	 * @return array{reason: string, barredBy: string, barredAt: string} The bar now in force.
	 *
	 * @throws InvalidArgumentException Without an account, without a reason, or on the administrator's own account.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function bar(string $userId, string $reason, string $barredBy): array {
		$userId = trim($userId);
		$reason = trim($reason);
		if ($userId === '' || $reason === '') {
			throw new InvalidArgumentException('A bar needs an account and a reason.');
		}

		if ($userId === $barredBy) {
			throw new InvalidArgumentException('An administrator cannot bar their own account.');
		}

		return $this->recorded(userId: $userId, bar: ['reason' => $reason, 'barredBy' => $barredBy, 'barredAt' => gmdate('Y-m-d\TH:i:s\Z')]);
	}//end bar()

	/**
	 * Store a bar on an account, replacing any earlier one, and keep the change on the trail.
	 *
	 * @param string                                                   $userId The account.
	 * @param array{reason: string, barredBy: string, barredAt: string} $bar    The bar.
	 *
	 * @return array{reason: string, barredBy: string, barredAt: string} The bar now in force.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	private function recorded(string $userId, array $bar): array {
		$bars   = $this->all();
		$before = ($bars[$userId] ?? []);
		$bars[$userId] = $bar;
		$this->store(bars: $bars);
		$this->audit->accepted(change: new HardeningFact(fact: 'principal.barred', before: $before, after: ['userId' => $userId] + $bar));

		return $bar;
	}//end recorded()

	/**
	 * Lift the bar on an account.
	 *
	 * @param string $userId   The account.
	 * @param string $liftedBy The administrator lifting it.
	 *
	 * @return bool True when a bar was lifted, false when the account was not barred.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function lift(string $userId, string $liftedBy): bool {
		$bars = $this->all();
		if (isset($bars[$userId]) === false) {
			return false;
		}

		$before = ['userId' => $userId] + $bars[$userId];
		unset($bars[$userId]);
		$this->store(bars: $bars);
		$this->audit->accepted(change: new HardeningFact(fact: 'principal.lifted', before: $before, after: ['userId' => $userId, 'liftedBy' => $liftedBy]));

		return true;
	}//end lift()

	/**
	 * Write the bars.
	 *
	 * @param array<string, array<string, string>> $bars The bars.
	 *
	 * @return void
	 */
	private function store(array $bars): void {
		$this->appConfig->setValueString('openregister', self::CONFIG_KEY, (string) json_encode((object) $bars));
	}//end store()
}//end class

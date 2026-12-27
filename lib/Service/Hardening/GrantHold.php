<?php

/**
 * Holds a grant over the administered share of a register for a second administrator.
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
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\GrantHoldInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Service\Authorization\AddedGrants;
use OCP\IAppConfig;

/**
 * A large grant pauses rather than being refused (D-5).
 *
 * An authorization edit that adds an entry to a rule, on a register or schema
 * whose share of a register is above the threshold, is not applied: it is
 * stored with its author and the authorization asked for. A different
 * administrator confirms it (the caller then applies it) or rejects it. The
 * attempt, the confirmation and the rejection are each written to the audit
 * trail. The threshold is the app config `grant_hold_share_percent`; unset or
 * 0 holds nothing, so no register changes behaviour until an administrator
 * sets it.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
class GrantHold implements GrantHoldInterface {

	/**
	 * The app configuration key holding the threshold, in per cent.
	 */
	public const THRESHOLD_KEY = 'grant_hold_share_percent';

	/**
	 * The app configuration key holding the grants waiting for a second administrator.
	 */
	public const HELD_KEY = 'hardening_held_grants';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig           $appConfig Stores the threshold and the held grants.
	 * @param GrantShare           $share     Measures a grant's share of a register.
	 * @param HardeningAuditWriter $audit     Records the attempt and the outcome.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly GrantShare $share,
		private readonly HardeningAuditWriter $audit,
	) {
	}//end __construct()

	/**
	 * The threshold in per cent; 0 when unset, so nothing is held.
	 *
	 * @return float The threshold.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function threshold(): float {
		$value = trim($this->appConfig->getValueString('openregister', self::THRESHOLD_KEY, ''));
		if (is_numeric($value) === false) {
			return 0.0;
		}

		return max(0.0, (float) $value);
	}//end threshold()

	/**
	 * Hold an authorization edit when it adds a grant over the threshold.
	 *
	 * @param RegisterInterface|SchemaInterface $target      The register or schema being edited.
	 * @param array<string, mixed>              $document    The incoming document.
	 * @param string                            $requestedBy The administrator making the edit.
	 *
	 * @return array<string, mixed>|null The held grant, or null when the edit may go on.
	 *
	 * @throws InvalidArgumentException When the target is not a stored register or schema.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	#[\Override]
	public function hold(RegisterInterface|SchemaInterface $target, array $document, string $requestedBy): ?array {
		if ($target instanceof Register === false && $target instanceof Schema === false) {
			throw new InvalidArgumentException('A grant is held on a stored register or schema.');
		}

		$over = $this->overThreshold(target: $target, document: $document);
		if ($over === null) {
			return null;
		}

		$held = $this->identify(target: $target) + ['authorization' => self::askedOf(document: $document)] + $over + [
			'requestedBy' => $requestedBy,
			'requestedAt' => gmdate('Y-m-d\TH:i:s\Z'),
		];
		$this->record(target: $target, held: $held);

		return $held;
	}//end hold()

	/**
	 * The grants an edit adds and the share they reach, when that share is above the threshold.
	 *
	 * @param Register|Schema      $target   The register or schema being edited.
	 * @param array<string, mixed> $document The incoming document.
	 *
	 * @return array{actions: mixed, share: float, threshold: float}|null Null when the edit may go on.
	 */
	private function overThreshold(Register|Schema $target, array $document): ?array {
		$actions = $this->addedActions(target: $target, document: $document);
		if ($actions === []) {
			return null;
		}

		$threshold = $this->threshold();
		$share     = $this->shareOf(target: $target);
		if ($share <= $threshold) {
			return null;
		}

		return ['actions' => $actions, 'share' => round($share, 2), 'threshold' => $threshold];
	}//end overThreshold()

	/**
	 * The grants an edit adds; none while no threshold is set or the edit leaves the authorization alone.
	 *
	 * @param Register|Schema      $target   The register or schema being edited.
	 * @param array<string, mixed> $document The incoming document.
	 *
	 * @return array<mixed> The added grants.
	 */
	private function addedActions(Register|Schema $target, array $document): array {
		if ($this->threshold() <= 0.0 || array_key_exists('authorization', $document) === false) {
			return [];
		}

		return (new AddedGrants())->between(old: $target->getAuthorization(), new: self::askedOf(document: $document));
	}//end addedActions()

	/**
	 * The authorization a document asks for; anything but an array asks for none.
	 *
	 * @param array<string, mixed> $document The incoming document.
	 *
	 * @return array<mixed> The authorization asked for.
	 */
	private static function askedOf(array $document): array {
		$asked = ($document['authorization'] ?? []);
		if (is_array($asked) === false) {
			return [];
		}

		return $asked;
	}//end askedOf()

	/**
	 * The id, kind, target id and name a new held grant starts with.
	 *
	 * @param Register|Schema $target The register or schema being edited.
	 *
	 * @return array<string, mixed> The first fields of the held grant.
	 */
	private function identify(Register|Schema $target): array {
		return [
			'id'       => bin2hex(random_bytes(8)),
			'kind'     => $this->kindOf(target: $target),
			'targetId' => (int) $target->getId(),
			'name'     => (string) ($target->getTitle() ?? $target->getSlug() ?? $target->getId()),
		];
	}//end identify()

	/**
	 * Add a held grant to the waiting list and record the attempt.
	 *
	 * @param Register|Schema      $target The register or schema being edited.
	 * @param array<string, mixed> $held   The held grant.
	 *
	 * @return void
	 */
	private function record(Register|Schema $target, array $held): void {
		$all = $this->all();
		$all[$held['id']] = $held;
		$this->store(held: $all);
		$this->audit->accepted(
			change: new HardeningFact(fact: 'grant.held', before: ($target->getAuthorization() ?? []), after: $held)
		);
	}//end record()

	/**
	 * Every grant waiting for a second administrator, by id.
	 *
	 * @return array<string, array<string, mixed>> The held grants.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function all(): array {
		// JSON turns an all-digit id into an integer key, so the key type is not checked.
		$stored = json_decode($this->appConfig->getValueString('openregister', self::HELD_KEY, '{}'), true);
		if (is_array($stored) === false) {
			return [];
		}

		return array_filter(
			$stored,
			static fn (mixed $held, mixed $id): bool => is_array($held) === true
				&& in_array(($held['kind'] ?? null), ['register', 'schema'], true) === true
				&& is_int($held['targetId'] ?? null) === true,
			ARRAY_FILTER_USE_BOTH
		);
	}//end all()

	/**
	 * Take a held grant for confirmation: removed from the waiting list and recorded.
	 *
	 * The caller applies the returned authorization to the target.
	 *
	 * @param string $id          The held grant.
	 * @param string $confirmedBy The administrator confirming it.
	 *
	 * @return array<string, mixed>|null The held grant, or null when there is none with that id.
	 *
	 * @throws InvalidArgumentException When the confirming administrator made the grant.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function confirm(string $id, string $confirmedBy): ?array {
		return $this->settle(id: $id, secondAdmin: $confirmedBy, fact: 'grant.confirmed');
	}//end confirm()

	/**
	 * Reject a held grant: removed from the waiting list, recorded, never applied.
	 *
	 * @param string $id         The held grant.
	 * @param string $rejectedBy The administrator rejecting it.
	 *
	 * @return array<string, mixed>|null The held grant, or null when there is none with that id.
	 *
	 * @throws InvalidArgumentException When the rejecting administrator made the grant.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function reject(string $id, string $rejectedBy): ?array {
		return $this->settle(id: $id, secondAdmin: $rejectedBy, fact: 'grant.rejected');
	}//end reject()

	/**
	 * Remove a held grant on a second administrator's word and record the outcome.
	 *
	 * @param string $id          The held grant.
	 * @param string $secondAdmin The second administrator.
	 * @param string $fact        `grant.confirmed` or `grant.rejected`.
	 *
	 * @return array<string, mixed>|null The held grant, or null when there is none with that id.
	 *
	 * @throws InvalidArgumentException When the second administrator is the one who made the grant.
	 */
	private function settle(string $id, string $secondAdmin, string $fact): ?array {
		$all = $this->all();
		if (isset($all[$id]) === false) {
			return null;
		}

		$held = $all[$id];
		if ($secondAdmin === '' || $secondAdmin === ($held['requestedBy'] ?? '')) {
			throw new InvalidArgumentException('A held grant is settled by a different administrator than the one who made it.');
		}

		unset($all[$id]);
		$this->store(held: $all);
		$this->audit->accepted(change: new HardeningFact(fact: $fact, before: $held, after: ['id' => $id, 'by' => $secondAdmin]));

		return $held;
	}//end settle()

	/**
	 * The kind of a target, as the held grant names it.
	 *
	 * @param Register|Schema $target The target.
	 *
	 * @return string `register` or `schema`.
	 */
	private function kindOf(Register|Schema $target): string {
		if ($target instanceof Register) {
			return 'register';
		}

		return 'schema';
	}//end kindOf()

	/**
	 * The share, in per cent, of a register a grant on the target reaches.
	 *
	 * @param Register|Schema $target The target.
	 *
	 * @return float The share.
	 */
	private function shareOf(Register|Schema $target): float {
		if ($target instanceof Register) {
			return $this->share->ofRegister(register: $target);
		}

		return $this->share->ofSchema(schema: $target);
	}//end shareOf()

	/**
	 * Write the held grants.
	 *
	 * @param array<string, array<string, mixed>> $held The held grants.
	 *
	 * @return void
	 */
	private function store(array $held): void {
		$this->appConfig->setValueString('openregister', self::HELD_KEY, (string) json_encode((object) $held));
	}//end store()
}//end class

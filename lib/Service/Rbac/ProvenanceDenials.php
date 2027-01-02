<?php

/**
 * Attaches a deny to the grant record ProvenanceResolver found for an action.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The deny half of a provenance record, split out of {@see ProvenanceResolver}.
 *
 * An enforced deny replaces the grant and names the rule it beat; a staged one
 * rides beside the grant that still stands, as `stagedDeny`.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class ProvenanceDenials {

	/**
	 * The provenance record of an action: its grant with the deny the resolver found attached.
	 *
	 * @param array<string, mixed> $grant    The grant half of the record.
	 * @param array|null           $denial   The denial the resolver found, or null.
	 * @param bool                 $enforced Whether denials are enforced, or only staged.
	 *
	 * @return array<string, mixed> The provenance record.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function attach(array $grant, ?array $denial, bool $enforced): array {
		if ($enforced === true) {
			return $this->withDenial(grant: $grant, denial: $denial);
		}

		return $this->withStagedDenial(grant: $grant, denial: $denial);
	}//end attach()

	/**
	 * Attach an enforced denial to a grant record: the denial is the answer.
	 *
	 * @param array<string, mixed> $grant  The grant half of the record.
	 * @param array|null           $denial The denial the resolver found, or null.
	 *
	 * @return array<string, mixed> The provenance record.
	 */
	private function withDenial(array $grant, ?array $denial): array {
		// An enforced denial is the answer, whatever the grant said. Reporting
		// the grant as the source with a deny attached would describe the rule
		// that LOST, and an administrator reading it would go and edit that one.
		if ($denial !== null) {
			return $this->deniedRecord(grant: $grant, denial: $denial);
		}

		return $this->withStagedDenial(grant: $grant, denial: null);
	}//end withDenial()

	/**
	 * Attach a denial that does not change the answer yet: staged beside the grant.
	 *
	 * @param array<string, mixed> $grant  The grant half of the record.
	 * @param array|null           $denial The denial the resolver found, or null.
	 *
	 * @return array<string, mixed> The provenance record.
	 */
	private function withStagedDenial(array $grant, ?array $denial): array {
		// A staged denial rides beside the grant that still stands. This is the
		// dry run made readable: the verb is there today and this is the rule
		// that takes it away the day the switch moves (D15).
		$grant['deny'] = null;
		$grant['stagedDeny'] = $denial;
		$grant['wouldHaveBeenGrantedBy'] = null;

		return $grant;
	}//end withStagedDenial()

	/**
	 * The record of an action an enforced denial removed.
	 *
	 * @param array<string, mixed> $grant  The grant half the deny beat.
	 * @param array                $denial The denial.
	 *
	 * @return array<string, mixed> The provenance record.
	 */
	private function deniedRecord(array $grant, array $denial): array {
		return [
			'action' => $grant['action'],
			'granted' => false,
			'source' => ProvenanceResolver::SOURCE_DENY,
			'rule' => ($denial['rule'] ?? null),
			'principal' => ($denial['principal'] ?? null),
			'role' => null,
			'deny' => $denial,
			'stagedDeny' => null,
			'wouldHaveBeenGrantedBy' => self::beatenBy(grant: $grant),
		];
	}//end deniedRecord()

	/**
	 * The rule the deny beat, named rather than dropped: two rules in tension is
	 * what an administrator has to see to resolve it, and a deny reported alone
	 * reads as "nobody ever granted you this".
	 *
	 * @param array<string, mixed> $grant The grant half the deny beat.
	 *
	 * @return mixed The grant's source when it granted, otherwise null.
	 */
	private static function beatenBy(array $grant): mixed {
		if ($grant['granted'] === true) {
			return $grant['source'];
		}

		return null;
	}//end beatenBy()
}//end class

<?php

/**
 * OpenRegister Chain Task Template
 *
 * The task template an approval chain migrates to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair\Support;


/**
 * The template of a migrated approval chain: a stable id per schema and name, and its declared positions.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
 */
final class ChainTaskTemplate {

	/**
	 * Deterministic template-id namespace. MUST equal the one
	 * {@see \OCA\OpenRegister\Service\ApprovalChainAnnotationInstaller}
	 * derives from, so the gate finds the sequences this step opens.
	 *
	 * @var string
	 */
	private const TEMPLATE_ID_NS = 'or-approval-template';

	/**
	 * The derived template for a chain row.
	 *
	 * Deterministic and identical to what the annotation compiler derives
	 * for the same (schema, chain key), so gate lookups and migrated
	 * sequences meet on one template id. Separation of duties is recorded as
	 * OFF for a chain the migration cannot see a declaration for, which is
	 * exactly the retired engine's behaviour for pure-CRUD chains.
	 *
	 * @param array<string, mixed> $chain    The legacy chain row.
	 * @param int|null             $schemaId The chain's schema id, null for a legacy chain without one.
	 *
	 * @return array<string, mixed> The template.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
	 */
	public function of(array $chain, ?int $schemaId): array {
		return [
			'templateId' => self::templateIdOf(chain: $chain, schemaId: $schemaId),
			'templateVersion' => 1,
			'name' => (string)$chain['name'],
			'schemaId' => $schemaId,
			'separationOfDuties' => false,
			'migratedFromChainId' => (int)$chain['id'],
			'positions' => self::templatePositions(chain: $chain),
		];
	}//end of()

	/**
	 * The positions a chain declares: every declared step with a role, numbered in order.
	 *
	 * @param array $chain The legacy chain row
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function templatePositions(array $chain): array {
		$declared = json_decode((string)($chain['steps'] ?? '[]'), true);
		if (is_array($declared) === false) {
			return [];
		}

		$entries = array_filter($declared, static fn (mixed $entry): bool => self::declaresPosition(entry: $entry));
		$positions = [];
		foreach (array_values($entries) as $index => $entry) {
			$positions[] = self::positionOf(entry: $entry, order: $index + 1);
		}

		return $positions;
	}//end templatePositions()

	/**
	 * Whether a declared chain entry is a position: an entry that names a role.
	 *
	 * @param mixed $entry The declared entry
	 *
	 * @return bool
	 */
	private static function declaresPosition(mixed $entry): bool {
		return is_array($entry) === true && trim((string)($entry['role'] ?? '')) !== '';
	}//end declaresPosition()

	/**
	 * One template position from a declared entry; the entry's own order wins over its place.
	 *
	 * @param array $entry The declared entry
	 * @param int   $order Its place among the declared positions, from 1
	 *
	 * @return array<string, mixed>
	 */
	private static function positionOf(array $entry, int $order): array {
		return [
			'order' => (int)($entry['order'] ?? $order),
			'role' => trim((string)$entry['role']),
			'statusOnApprove' => ($entry['statusOnApprove'] ?? null),
			'statusOnReject' => ($entry['statusOnReject'] ?? null),
		];
	}//end positionOf()

	/**
	 * A stable uuid-shaped template id per schema (or per legacy chain without one) and chain name.
	 *
	 * @param array $chain The legacy chain row
	 * @param int|null $schemaId The chain's schema id, null for a legacy chain without one.
	 *
	 * @return string
	 */
	private static function templateIdOf(array $chain, ?int $schemaId): string {
		$schemaPart = 'legacy:' . (string)$chain['id'];
		if ($schemaId !== null) {
			$schemaPart = (string)$schemaId;
		}

		// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only derives a stable identifier, not a security value.
		$hash = md5(self::TEMPLATE_ID_NS . ':' . $schemaPart . ':' . (string)$chain['name']);

		return implode('-', [substr($hash, 0, 8), substr($hash, 8, 4), substr($hash, 12, 4), substr($hash, 16, 4), substr($hash, 20, 12)]);
	}//end templateIdOf()
}//end class

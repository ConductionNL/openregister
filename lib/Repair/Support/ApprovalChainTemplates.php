<?php

/**
 * ApprovalChainTemplates: the task template a legacy approval chain migrates to.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair\Support;

/**
 * Derives the deterministic task template of a legacy approval chain: the
 * same template id the annotation compiler derives for the same (schema,
 * chain name), so gate lookups and migrated sequences meet on one template.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
 */
final class ApprovalChainTemplates {

	/**
	 * Deterministic template-id namespace. MUST equal the one
	 * {@see \OCA\OpenRegister\Service\ApprovalChainAnnotationInstaller}
	 * derives from, so the gate finds the sequences the migration opens.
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
	 * @param array<string, mixed> $chain The legacy chain row.
	 *
	 * @return array<string, mixed> The template.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
	 */
	public static function templateFor(array $chain): array {
		return [
			'templateId' => self::templateIdOf(chain: $chain),
			'templateVersion' => 1,
			'name' => (string)$chain['name'],
			'schemaId' => self::schemaIdOf(chain: $chain),
			'separationOfDuties' => false,
			'migratedFromChainId' => (int)$chain['id'],
			'positions' => self::templatePositions(chain: $chain),
		];
	}//end templateFor()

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
	 *
	 * @return string
	 */
	private static function templateIdOf(array $chain): string {
		$schemaId = self::schemaIdOf(chain: $chain);
		$schemaPart = 'legacy:' . (string)$chain['id'];
		if ($schemaId !== null) {
			$schemaPart = (string)$schemaId;
		}

		// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only derives a stable identifier, not a security value.
		$hash = md5(self::TEMPLATE_ID_NS . ':' . $schemaPart . ':' . (string)$chain['name']);

		return implode('-', [substr($hash, 0, 8), substr($hash, 8, 4), substr($hash, 12, 4), substr($hash, 16, 4), substr($hash, 20, 12)]);
	}//end templateIdOf()

	/**
	 * The schema a legacy chain belongs to, or null for a chain without one.
	 *
	 * @param array $chain The legacy chain row
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
	 */
	public static function schemaIdOf(array $chain): ?int {
		$schemaId = ($chain['schema_id'] ?? null);
		if ($schemaId === null) {
			return null;
		}

		return (int)$schemaId;
	}//end schemaIdOf()
}//end class

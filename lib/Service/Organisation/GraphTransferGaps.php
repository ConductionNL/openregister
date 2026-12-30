<?php

/**
 * GraphTransferGaps — what makes an object-graph transfer plan impossible.
 *
 * A plan is refused when it reaches a schema without a policy, or when it would
 * move an object that belongs to another organisation than the one the transfer
 * leaves. Split out of ObjectGraphTransfer, which keeps the walk, the plan and
 * the apply.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Organisation;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The gaps that refuse a transfer plan.
 */
final class GraphTransferGaps {

	/**
	 * Constructor.
	 *
	 * @param list<ObjectEntity>    $reached  The objects the walk reached from the root.
	 * @param array<string, string> $policies The policy per schema id.
	 * @param string                $source   The organisation the transfer leaves.
	 */
	public function __construct(
		private readonly array $reached,
		private readonly array $policies,
		private readonly string $source,
	) {
	}//end __construct()

	/**
	 * The schema ids of the reached objects that have no policy.
	 *
	 * @return array<string, string> The schema ids, keyed by themselves.
	 */
	private function unpolicedSchemas(): array {
		$missing = [];
		foreach ($this->reached as $object) {
			$schema = (string)$object->getSchema();
			if (array_key_exists($schema, $this->policies) === false) {
				$missing[$schema] = $schema;
			}
		}

		return $missing;
	}//end unpolicedSchemas()

	/**
	 * The reached objects whose schema's policy is move.
	 *
	 * @return list<ObjectEntity>
	 */
	private function moved(): array {
		$policies = $this->policies;
		return array_values(
			array_filter(
				$this->reached,
				static fn (ObjectEntity $object): bool => ($policies[(string)$object->getSchema()] ?? null) === ObjectGraphTransfer::POLICY_MOVE
			)
		);
	}//end moved()

	/**
	 * The uuids of the moved objects that belong to another organisation than the source.
	 *
	 * @return list<string>
	 */
	private function foreignUuids(): array {
		$foreign = [];
		foreach ($this->moved() as $object) {
			if ((string)$object->getOrganisation() !== $this->source) {
				$foreign[] = (string)$object->getUuid();
			}
		}

		return $foreign;
	}//end foreignUuids()

	/**
	 * Refuse a plan that reaches a schema without a policy or moves an object of another organisation.
	 *
	 * @return void
	 *
	 * @throws ObjectGraphTransferRefusal When either list is not empty.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
	 */
	public function refuse(): void {
		$missing = $this->unpolicedSchemas();
		if ($missing !== []) {
			throw self::refusal(reason: 'Name a policy (move, copy or drop) for the schemas the transfer reaches: ', items: $missing);
		}

		$foreign = $this->foreignUuids();
		if ($foreign !== []) {
			throw self::refusal(
				reason: 'These objects belong to another organisation than the one the transfer leaves and cannot be moved; copy or drop them: ',
				items: $foreign
			);
		}
	}//end refuse()

	/**
	 * A 400 refusal: the reason followed by the items it names, comma separated.
	 *
	 * @param string               $reason The reason, ending where the items start.
	 * @param array<mixed, string> $items  The schemas or objects it names.
	 *
	 * @return ObjectGraphTransferRefusal The refusal.
	 */
	private static function refusal(string $reason, array $items): ObjectGraphTransferRefusal {
		return new ObjectGraphTransferRefusal($reason.implode(', ', array_values($items)), 400);
	}//end refusal()
}//end class

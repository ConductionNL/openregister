<?php

/**
 * OpenRegister ChangeGateSchemas
 *
 * Reads the written object's schema and the change gates its
 * `x-openregister-approval-chains` declare.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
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

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Task\ChangeGateDeclaration;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * The change gates a written object's schema declares.
 *
 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
 */
class ChangeGateSchemas {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemas Resolves the written object's schema.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()

	/**
	 * The chain entries of the object's schema that declare a change gate, keyed by chain.
	 *
	 * @param ObjectEntity $object The written object.
	 *
	 * @return array<string, array<string, mixed>> The entries.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	public function changeGatesOf(ObjectEntity $object): array {
		$gated = [];
		foreach ($this->approvalChainsOf(object: $object) as $chainKey => $spec) {
			if ($this->isChangeGate(chainKey: $chainKey, spec: $spec) === true) {
				$gated[$chainKey] = $spec;
			}
		}

		return $gated;
	}//end changeGatesOf()

	/**
	 * The approval chains the object's schema declares, or none.
	 *
	 * @param ObjectEntity $object The written object.
	 *
	 * @return array<mixed, mixed> The `x-openregister-approval-chains` entries.
	 */
	private function approvalChainsOf(ObjectEntity $object): array {
		$schema = $this->schemaOf(object: $object);
		if ($schema === null) {
			return [];
		}

		$chains = (($schema->getConfiguration() ?? [])['x-openregister-approval-chains'] ?? null);
		if (is_array($chains) === false) {
			return [];
		}

		return $chains;
	}//end approvalChainsOf()

	/**
	 * Whether an approval chain entry declares a change gate.
	 *
	 * @param mixed $chainKey The chain key.
	 * @param mixed $spec     The chain entry.
	 *
	 * @return bool True for a named entry that declares a change gate.
	 *
	 * @phpstan-assert-if-true string $chainKey
	 * @phpstan-assert-if-true array<string, mixed> $spec
	 */
	private function isChangeGate(mixed $chainKey, mixed $spec): bool {
		return is_string($chainKey) === true && is_array($spec) === true && ChangeGateDeclaration::declaredIn(chain: $spec) === true;
	}//end isChangeGate()

	/**
	 * The written object's schema, or null when it names none that exists.
	 *
	 * @param ObjectEntity $object The written object.
	 *
	 * @return Schema|null
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	public function schemaOf(ObjectEntity $object): ?Schema {
		$reference = $object->getSchema();
		if ($reference === null || (string)$reference === '') {
			return null;
		}

		try {
			return $this->schemas->find(id: $reference, _rbac: false, _multitenancy: false);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end schemaOf()
}//end class

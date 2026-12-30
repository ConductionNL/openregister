<?php

/**
 * OpenRegister FlowFromObject
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowShares;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The stored flow a `flow` object stands for: the inverse of FlowObjectFields.
 *
 * The definition comes from the object's data, the uuid, owner and organisation
 * from the object's own metadata, so the object's RBAC and multitenancy decide who
 * reads it. The last-run fields are not part of the object; they stay unset here
 * and are read from the runs.
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */
final class FlowFromObject {

	/**
	 * The definition fields that hold a whole number.
	 *
	 * @var list<string>
	 */
	private const INTEGERS = ['version', 'retentionDays'];

	/**
	 * The definition fields that hold a yes or no.
	 *
	 * @var list<string>
	 */
	private const BOOLEANS = ['enabled', 'auditEnabled'];

	/**
	 * The definition fields stored on the flow as text, though an object may hold them as a structure.
	 *
	 * @var list<string>
	 */
	private const TEXTS = ['configuration'];

	/**
	 * The flow a `flow` object stands for.
	 *
	 * @param ObjectEntity $object The `flow` object.
	 *
	 * @return Flow The flow, not stored: it has no row id.
	 *
	 * @throws \InvalidArgumentException When the object's `sharedWith` is not a list of valid entries.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
	 */
	public function toFlow(ObjectEntity $object): Flow {
		return $this->fromParts(
			data: (array) ($object->getObject() ?? []),
			uuid: $object->getUuid(),
			owner: $object->getOwner(),
			organisation: $object->getOrganisation()
		);
	}//end toFlow()

	/**
	 * The flow a `flow` object stands for, from the object's data and metadata held apart.
	 *
	 * The trigger lookup holds these parts in the shared read cache, where an
	 * object entity cannot be kept.
	 *
	 * @param array<string, mixed> $data         The object's data.
	 * @param string|null          $uuid         The object's uuid.
	 * @param string|null          $owner        The object's owner.
	 * @param string|null          $organisation The object's organisation.
	 *
	 * @return Flow The flow, not stored: it has no row id.
	 *
	 * @throws \InvalidArgumentException When `sharedWith` is not a list of valid entries.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
	 */
	public function fromParts(array $data, ?string $uuid, ?string $owner, ?string $organisation): Flow {
		$flow = new Flow();
		foreach (FlowObjectFields::DEFINITION as $field) {
			if ($field === 'sharedWith' || ($data[$field] ?? null) === null) {
				continue;
			}

			$flow->{'set'.ucfirst($field)}($this->value(field: $field, value: $data[$field]));
		}

		$flow->applyShares(FlowShares::normalise(entries: ($data['sharedWith'] ?? [])));
		$flow->setUuid($uuid);
		$flow->setOwner($owner);
		$flow->setOrganisation($organisation);

		return $flow;
	}//end fromParts()

	/**
	 * One field's value in the type the flow stores it in.
	 *
	 * @param string $field The definition field.
	 * @param mixed  $value Its value in the object.
	 *
	 * @return mixed The value for the flow's setter.
	 */
	private function value(string $field, mixed $value): mixed {
		if (in_array($field, self::INTEGERS, true) === true) {
			return (int) $value;
		}

		if (in_array($field, self::BOOLEANS, true) === true) {
			return (bool) $value;
		}

		if (in_array($field, self::TEXTS, true) === true && is_string($value) === false) {
			return json_encode($value, JSON_THROW_ON_ERROR);
		}

		return $value;
	}//end value()
}//end class

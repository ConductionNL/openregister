<?php

/**
 * OpenRegister RegistryIdentities
 *
 * Reads a schema's `x-openregister-registry` annotation and derives the
 * registry identity a subscription is matched on: from the annotation and
 * the object when a subscription is requested, from the stored row after.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Registry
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

namespace OCA\OpenRegister\Service\Registry;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegistrySubscription;
use OCA\OpenRegister\Db\Schema;

/**
 * The registry annotation and identity reads of {@see RegistrySubscriptionService}.
 *
 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-a-schema-declares-which-registry-owns-which-properties
 */
final class RegistryIdentities {

	/**
	 * Read a schema's `x-openregister-registry` annotation, or null when the
	 * schema does not declare one.
	 *
	 * @param Schema $schema The schema to read.
	 *
	 * @return array{registry: string, identity: string, owned: array<int, string>}|null
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-a-schema-declares-which-registry-owns-which-properties
	 */
	public function annotationFor(Schema $schema): ?array {
		$configuration = ($schema->getConfiguration() ?? []);
		$annotation = ($configuration['x-openregister-registry'] ?? null);
		if (is_array($annotation) === false) {
			return null;
		}

		return [
			'registry' => (string)($annotation['registry'] ?? ''),
			'identity' => (string)($annotation['identity'] ?? ''),
			'owned' => self::ownedOf(annotation: $annotation),
		];
	}//end annotationFor()

	/**
	 * The registry identity an object is subscribed under, from its schema's annotation.
	 *
	 * @param ObjectEntity $object The object to subscribe.
	 * @param Schema       $schema The object's schema (must declare `x-openregister-registry`).
	 *
	 * @return RegistryIdentity The registry and the object's identity value there.
	 *
	 * @throws InvalidArgumentException When the schema declares no registry annotation,
	 *                                  or the object has no value for the identity property.
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-object-carries-a-subscription-state-a-user-can-request-or-end
	 */
	public function forRequest(ObjectEntity $object, Schema $schema): RegistryIdentity {
		$annotation = $this->annotationFor(schema: $schema);
		if ($annotation === null) {
			throw new InvalidArgumentException(
				'Schema "' . ((string)$schema->getSlug()) . '" does not declare x-openregister-registry.'
			);
		}

		return new RegistryIdentity(
			registry: $annotation['registry'],
			identityValue: self::identityValueOf(object: $object, annotation: $annotation)
		);
	}//end forRequest()

	/**
	 * The registry identity a stored subscription row was matched on.
	 *
	 * @param RegistrySubscription $row The subscription row.
	 *
	 * @return RegistryIdentity The registry and the identity value there.
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-object-carries-a-subscription-state-a-user-can-request-or-end
	 */
	public function ofRow(RegistrySubscription $row): RegistryIdentity {
		return new RegistryIdentity(registry: (string)$row->getRegistry(), identityValue: (string)$row->getIdentityValue());
	}//end ofRow()

	/**
	 * The property names an annotation says the registry owns, as strings; none when `owned` is not a list.
	 *
	 * @param array<string, mixed> $annotation The `x-openregister-registry` annotation.
	 *
	 * @return array<int, string> The owned property names.
	 */
	private static function ownedOf(array $annotation): array {
		$owned = $annotation['owned'] ?? [];
		if (is_array($owned) === false) {
			return [];
		}

		return array_values(array_map('strval', $owned));
	}//end ownedOf()

	/**
	 * The object's value for the annotation's identity property.
	 *
	 * @param ObjectEntity                                                       $object     The object to subscribe.
	 * @param array{registry: string, identity: string, owned: array<int, string>} $annotation The schema's annotation.
	 *
	 * @return string The identity value.
	 *
	 * @throws InvalidArgumentException When the object has no value for it.
	 */
	private static function identityValueOf(ObjectEntity $object, array $annotation): string {
		$identityValue = (string)($object->getObject()[$annotation['identity']] ?? '');
		if ($identityValue === '') {
			throw new InvalidArgumentException(
				'Object has no value for identity property "' . $annotation['identity'] . '".'
			);
		}

		return $identityValue;
	}//end identityValueOf()
}//end class

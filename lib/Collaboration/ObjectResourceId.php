<?php

/**
 * OpenRegister Object Resource Id
 *
 * The id an object carries as a Nextcloud collaboration resource.
 *
 * @category Collaboration
 * @package  OCA\OpenRegister\Collaboration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-any-object-may-be-a-collaboration-resource-req-pcr-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Collaboration;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * An object's collaboration resource id, `<registerId>/<schemaId>/<uuid>`.
 *
 * Pure functions with no state and no collaborators (listed in phpmd.xml
 * StaticAccess), so the resource provider, the collections and the membership
 * read one shape. Split out of ObjectResourceProvider::parse() and
 * ObjectCollections::resourceId(), which delegate here.
 *
 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-any-object-may-be-a-collaboration-resource-req-pcr-001
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
 */
final class ObjectResourceId {

	/**
	 * The register, schema and uuid a resource id names, or null when it is not one.
	 *
	 * @param string $resourceId The resource id.
	 *
	 * @return array{register: int, schema: int, uuid: string}|null The parts.
	 *
	 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-any-object-may-be-a-collaboration-resource-req-pcr-001
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function parse(string $resourceId): ?array {
		if (preg_match('#^(\d+)/(\d+)/([A-Za-z0-9-]+)$#', $resourceId, $match) !== 1) {
			return null;
		}

		return ['register' => (int)$match[1], 'schema' => (int)$match[2], 'uuid' => $match[3]];
	}//end parse()

	/**
	 * The object's resource id, or null when it lacks one.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return string|null The id.
	 *
	 * @spec openspec/specs/platform-collaboration-resources/spec.md
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function fromObject(ObjectEntity $object): ?string {
		$id = (string)$object->getRegister() . '/' . (string)$object->getSchema() . '/' . (string)$object->getUuid();
		if (self::parse(resourceId: $id) === null) {
			return null;
		}

		return $id;
	}//end fromObject()
}//end class

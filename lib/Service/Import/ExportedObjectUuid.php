<?php

/**
 * The uuid an exported object carries in its `@self` block.
 *
 * Split out of InstanceFileCollector, which holds the file carrier; reading the uuid needs nothing but the
 * exported object, so the instance-set loader reaches it statically, as with the other stateless helpers
 * listed in phpmd.xml.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * Reads the uuid of an exported object.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
 */
final class ExportedObjectUuid {

	/**
	 * The uuid an exported object carries in its `@self` block.
	 *
	 * @param mixed $object The exported object.
	 *
	 * @return string|null The uuid, or null when it has none.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
	 */
	public static function of(mixed $object): string|null {
		if (is_array($object) === false || is_array($object['@self'] ?? null) === false) {
			return null;
		}

		$uuid = ($object['@self']['id'] ?? $object['@self']['uuid'] ?? null);
		if (is_string($uuid) === false || $uuid === '') {
			return null;
		}

		return $uuid;
	}//end of()
}//end class

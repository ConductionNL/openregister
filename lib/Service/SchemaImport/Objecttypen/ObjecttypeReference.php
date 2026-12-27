<?php

/**
 * OpenRegister Schema Import — ObjecttypeReference.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Objecttypen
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

namespace OCA\OpenRegister\Service\SchemaImport\Objecttypen;

use OCA\OpenRegister\Exception\SchemaImportException;

/**
 * An Objecttypen reference: the objecttype UUID, optionally pinned to a version (`<uuid>@<n>`).
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
 */
final class ObjecttypeReference {

	/**
	 * Constructor.
	 *
	 * @param string   $uuid    The objecttype UUID.
	 * @param int|null $version The pinned version, or null for the latest published one.
	 */
	public function __construct(
		public readonly string $uuid,
		public readonly ?int $version
	) {
	}//end __construct()

	/**
	 * Read `<uuid>` or `<uuid>@<version>`.
	 *
	 * @param string $reference The reference as the browse list or the provenance block carries it.
	 *
	 * @return self The parsed reference.
	 *
	 * @throws SchemaImportException When the reference is not a UUID with an optional integer version.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
	 */
	public static function parse(string $reference): self {
		$matched = preg_match('/^([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})(?:@([0-9]+))?$/i', trim($reference), $parts);
		if ($matched !== 1) {
			$message = sprintf('Not an objecttype reference: %s (expected <uuid> or <uuid>@<version>).', $reference);
			throw new SchemaImportException(message: $message, httpStatus: 422);
		}

		$version = null;
		if (isset($parts[2]) === true && $parts[2] !== '') {
			$version = (int) $parts[2];
		}

		return new self(uuid: strtolower($parts[1]), version: $version);
	}//end parse()

	/**
	 * The reference as text: the UUID, with `@<version>` when pinned.
	 *
	 * @return string The reference.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
	 */
	public function toString(): string {
		if ($this->version === null) {
			return $this->uuid;
		}

		return $this->uuid . '@' . $this->version;
	}//end toString()

}//end class

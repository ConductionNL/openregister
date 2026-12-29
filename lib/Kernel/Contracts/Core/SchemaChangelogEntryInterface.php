<?php

/**
 * SchemaChangelogEntryInterface: what a reader outside Core needs from a changelog entry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use DateTime;

/**
 * The schema, version and moment of one schema changelog entry.
 */
interface SchemaChangelogEntryInterface {

	/**
	 * The schema the entry belongs to.
	 *
	 * @return int|null The schema id.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-clients-see-a-breaking-change-on-the-schemas-responses
	 */
	public function getSchemaId(): ?int;

	/**
	 * The schema version the change produced.
	 *
	 * @return string|null The version.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-clients-see-a-breaking-change-on-the-schemas-responses
	 */
	public function getVersion(): ?string;

	/**
	 * When the change was recorded.
	 *
	 * @return DateTime|null The moment.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-clients-see-a-breaking-change-on-the-schemas-responses
	 */
	public function getCreated(): ?DateTime;
}//end interface

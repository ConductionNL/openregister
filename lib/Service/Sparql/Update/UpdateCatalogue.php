<?php

/**
 * OpenRegister UpdateCatalogue
 *
 * What the update mapping reads about registers and objects.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Update;

use OCA\OpenRegister\Service\Sparql\ObjectRef;

/**
 * What the update mapping reads about registers and objects.
 *
 * The mapping writes nothing and reads only through this port, so it can be
 * tested without a database; the write path (H.3) supplies the implementation.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
interface UpdateCatalogue {

	/**
	 * The schemas of a register the caller may write, keyed by schema slug.
	 *
	 * @param string $register The register slug.
	 *
	 * @return array<string,SchemaTarget>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function schemas(string $register): array;

	/**
	 * Whether the object exists (and is visible to the caller).
	 *
	 * @param ObjectRef $object The object.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function exists(ObjectRef $object): bool;
}//end interface

<?php

/**
 * SemanticTypeResolverInterface: Core's port for what callers outside the component use of SemanticTypeResolver.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Declares only what callers outside the component use of SemanticTypeResolver (the
 * semantic-object hand-off in Integrations); the rest of the class stays its own.
 */
interface SemanticTypeResolverInterface {

	/**
	 * Resolve a semantic-type URI to the schema that implements it; null when none is installed.
	 *
	 * @param string   $uri                 The canonical semantic-type URI (absolute IRI).
	 * @param int|null $consumingRegisterId The consuming schema's register id, used only to bias the tie-break.
	 *
	 * @return Schema|null The implementing schema, or null when none is installed.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function resolveSchemaByImplements(string $uri, ?int $consumingRegisterId = null): ?Schema;

	/**
	 * Find the register a resolved schema belongs to; null when it belongs to none.
	 *
	 * @param Schema $schema The resolved schema.
	 *
	 * @return Register|null The owning register, or null when none is found.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findRegisterForSchema(Schema $schema): ?Register;

	/**
	 * Clear the request-scoped resolve cache, so the next resolution sees schemas installed since.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function clearCache(): void;
}//end interface

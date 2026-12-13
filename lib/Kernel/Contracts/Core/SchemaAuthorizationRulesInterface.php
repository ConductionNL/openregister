<?php

/**
 * Core port: the rules a schema definition write is held to on its authorization block.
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

use OCA\OpenRegister\Db\Schema;

/**
 * What a definition writer outside Core asks before it stores a schema.
 *
 * Implemented by Service/Rbac/SchemaAuthorizationRules, which answers from the
 * same orphan-cleanup, cross-organisation and external-grant rules the schema
 * routes apply, so a schema written another way is held to the same answer.
 *
 * @spec openspec/specs/mcp-discovery/spec.md#requirement-a-definition-tool-holds-the-caller-to-the-rights-of-the-rest-routes
 */
interface SchemaAuthorizationRulesInterface {

	/**
	 * Whether a document changes the schema's `orphanCleanup` flag.
	 *
	 * @param Schema               $schema   The schema as stored, or a new one.
	 * @param array<string, mixed> $document The incoming document.
	 *
	 * @return bool True when the flag changes.
	 *
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 */
	public function changesOrphanCleanup(Schema $schema, array $document): bool;

	/**
	 * An authorization block in the form it is stored.
	 *
	 * @param mixed $authorization The block as sent.
	 *
	 * @return mixed The block as stored.
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-a-definition-tool-holds-the-caller-to-the-rights-of-the-rest-routes
	 */
	public function authorizationAsStored(mixed $authorization): mixed;

	/**
	 * Whether a new authorization block widens the cross-organisation marker.
	 *
	 * @param mixed $old The stored block, null for a new schema.
	 * @param mixed $new The block as it will be stored.
	 *
	 * @return bool True when the crossing widens.
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-a-definition-tool-holds-the-caller-to-the-rights-of-the-rest-routes
	 */
	public function widensCrossOrganisation(mixed $old, mixed $new): bool;

	/**
	 * Why an authorization block's external grants are refused, or null.
	 *
	 * @param array<string, mixed>|null $authorization The block as stored.
	 *
	 * @return array<string, mixed>|null The refusal, or null when the grants are acceptable.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function externalGrantRefusal(?array $authorization): ?array;
}//end interface

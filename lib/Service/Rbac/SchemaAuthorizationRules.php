<?php

/**
 * OpenRegister SchemaAuthorizationRules
 *
 * The orphan-cleanup, cross-organisation and external-grant rules a schema
 * definition write is held to, behind the Core port.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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
 * @spec openspec/specs/mcp-discovery/spec.md#requirement-a-definition-tool-holds-the-caller-to-the-rights-of-the-rest-routes
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaAuthorizationRulesInterface;

/**
 * Answers each rule from the rule object the schema routes ask.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) RbacRuleChecks / RbacChecks are the rule factories the schema routes use too.
 *
 * @spec openspec/specs/mcp-discovery/spec.md#requirement-a-definition-tool-holds-the-caller-to-the-rights-of-the-rest-routes
 */
final class SchemaAuthorizationRules implements SchemaAuthorizationRulesInterface {

	/**
	 * Whether a document changes the schema's `orphanCleanup` flag.
	 *
	 * @param Schema               $schema   The schema as stored, or a new one.
	 * @param array<string, mixed> $document The incoming document.
	 *
	 * @return bool True when the flag changes.
	 */
	#[\Override]
	public function changesOrphanCleanup(Schema $schema, array $document): bool {
		return RbacRuleChecks::orphanCleanupFlag()->changedBy(schema: $schema, document: $document);
	}//end changesOrphanCleanup()

	/**
	 * An authorization block in the form it is stored.
	 *
	 * @param mixed $authorization The block as sent.
	 *
	 * @return mixed The block as stored.
	 */
	#[\Override]
	public function authorizationAsStored(mixed $authorization): mixed {
		return RbacRuleChecks::crossOrganisationMarkerChange()->asStored(authorization: $authorization);
	}//end authorizationAsStored()

	/**
	 * Whether a new authorization block widens the cross-organisation marker.
	 *
	 * @param mixed $old The stored block, null for a new schema.
	 * @param mixed $new The block as it will be stored.
	 *
	 * @return bool True when the crossing widens.
	 */
	#[\Override]
	public function widensCrossOrganisation(mixed $old, mixed $new): bool {
		return RbacRuleChecks::crossOrganisationMarkerChange()->widens(old: $old, new: $new);
	}//end widensCrossOrganisation()

	/**
	 * Why an authorization block's external grants are refused, or null.
	 *
	 * @param array<string, mixed>|null $authorization The block as stored.
	 *
	 * @return array<string, mixed>|null The refusal, or null when the grants are acceptable.
	 */
	#[\Override]
	public function externalGrantRefusal(?array $authorization): ?array {
		return RbacChecks::externalGrants()->refusalFor($authorization);
	}//end externalGrantRefusal()
}//end class

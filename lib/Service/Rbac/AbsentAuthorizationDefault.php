<?php

/**
 * What a schema that declares no authorization means: a signed-in caller only.
 *
 * A schema whose effective authorization (its own block, else its register's)
 * is empty is readable by any authenticated caller and by nobody anonymous.
 * `public` is reached only by writing it: a rule naming the group `public`, or
 * the schema-level `public: true` opt-in. Every explicit shape keeps its exact
 * meaning; only the final rung of schema -> register -> default changes.
 *
 * A refusal that came from this default is logged once per schema per request,
 * naming the schema and the remedy, so an operator whose public page went blank
 * can grep for it. A refusal from a declared rule never produces this line.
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
 * @spec openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-an-unmarked-schema-must-require-an-authenticated-caller
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use Psr\Log\LoggerInterface;

/**
 * The absent-authorization default: authenticated, never anonymous.
 *
 * @spec openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-an-unmarked-schema-must-require-an-authenticated-caller
 */
final class AbsentAuthorizationDefault {

	/**
	 * The refusal-memory plane and cause this default records under.
	 */
	public const CAUSE = 'absent-default';

	/**
	 * Whether a block says nothing at all, so the default decides.
	 *
	 * The `public: true` opt-in is something said: it keeps the schema open.
	 *
	 * @param array|null $authorization The effective (cascaded) authorization block.
	 *
	 * @return bool True when the block is absent or empty.
	 *
	 * @spec openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-an-unmarked-schema-must-require-an-authenticated-caller
	 */
	public function decides(?array $authorization): bool {
		return empty($authorization) === true;
	}//end decides()

	/**
	 * Whether the default refuses this caller: an anonymous one on a block that says nothing.
	 *
	 * @param array|null  $authorization The effective (cascaded) authorization block.
	 * @param string|null $userId        The caller; null when anonymous.
	 *
	 * @return bool True when the caller must be refused on the default.
	 *
	 * @spec openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-an-unmarked-schema-must-require-an-authenticated-caller
	 */
	public function refuses(?array $authorization, ?string $userId): bool {
		return ($userId === null || $userId === '') && $this->decides(authorization: $authorization) === true;
	}//end refuses()

	/**
	 * Log a refusal on the default, once per schema per request.
	 *
	 * Keyed by schema only, not by action or plane, so a list endpoint that
	 * refuses every row, and the find that follows it, log one line between them.
	 *
	 * @param LoggerInterface $logger The logger.
	 * @param Schema          $schema The schema refused on.
	 * @param string          $action The verb refused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-a-refusal-on-the-default-must-be-observable
	 */
	public function record(LoggerInterface $logger, Schema $schema, string $action): void {
		$schemaId = (string)$schema->getId();
		$first = (new AuthorizationRuleEvaluator())->firstRefusal(plane: self::CAUSE, entityType: 'schema:' . $schemaId, action: '*', cause: self::CAUSE);
		if ($first === false) {
			return;
		}

		$name = (string)($schema->getSlug() ?? $schema->getTitle() ?? $schemaId);
		$logger->info(
			message: '[RBAC] Anonymous caller refused on schema "' . $name . '": it declares no authorization,'
				. ' and a schema without authorization is readable by signed-in users only. To open it to'
				. ' anonymous callers, give the schema (or its register) an authorization block with a read'
				. ' rule for the group `public`; to keep it closed, declare its authorization',
			context: [
				'file'     => __FILE__,
				'line'     => __LINE__,
				'schemaId' => $schemaId,
				'schema'   => $name,
				'action'   => $action,
				'cause'    => self::CAUSE,
			]
		);
	}//end record()
}//end class

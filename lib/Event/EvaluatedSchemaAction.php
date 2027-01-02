<?php

/**
 * OpenRegister EvaluatedSchemaAction
 *
 * The question a permission decision answered: which action, on which schema, for whom.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/declared-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCA\OpenRegister\Db\Schema;

/**
 * The schema, action and user a permission decision was reached for.
 *
 * Carried by the telemetry events that report a decision
 * ({@see ActionEvaluatedEvent}, {@see CustomScopeEvaluatedEvent}).
 *
 * @spec openspec/specs/declared-actions/spec.md
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class EvaluatedSchemaAction {
	/**
	 * Constructor.
	 *
	 * @param Schema      $schema Schema the action was evaluated against.
	 * @param string      $action The action verb, canonical or declared.
	 * @param string|null $userId The acting user's UID, or null for an anonymous principal.
	 */
	public function __construct(
		public readonly Schema $schema,
		public readonly string $action,
		public readonly ?string $userId,
	) {
	}//end __construct()
}//end class

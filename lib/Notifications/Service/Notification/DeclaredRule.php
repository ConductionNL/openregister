<?php

/**
 * A notification rule as a schema declares it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Db\Schema;

/**
 * A notification rule as a schema declares it: its key, its declaration, the
 * schema it is declared on and the subject of the trigger it answers.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class DeclaredRule {
	/**
	 * Constructor.
	 *
	 * @param string               $ruleId     The rule's annotation key.
	 * @param array<string, mixed> $spec       The rule declaration.
	 * @param Schema               $schema     The object's schema.
	 * @param string               $subjectKey Canonical notification subject for the trigger.
	 */
	public function __construct(
		public readonly string $ruleId,
		public readonly array $spec,
		public readonly Schema $schema,
		public readonly string $subjectKey,
	) {
	}//end __construct()
}//end class

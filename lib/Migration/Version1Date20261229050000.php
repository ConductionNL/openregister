<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Drops `openregister_feedback`, the message ratings of the retired chat engine.
 *
 * Only the removed chat controllers wrote or read it. Hermiq's migration window
 * for the old chat tables is closed (openregister#17233).
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/chat-engine-remains/specs/chat-ai/spec.md#requirement-the-retired-chat-engine-leaves-nothing-behind
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Drops the chat feedback table.
 *
 * @spec openspec/changes/chat-engine-remains/specs/chat-ai/spec.md#requirement-the-retired-chat-engine-leaves-nothing-behind
 */
class Version1Date20261229050000 extends TargetedMigrationStep {

	/**
	 * The table this step drops.
	 */
	public const FEEDBACK_TABLE = 'openregister_feedback';

	/**
	 * Drop `openregister_feedback` when it is there.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Returns the schema wrapper.
	 * @param array<string, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The schema, changed or not; returning it keeps the shared snapshot.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's.
	 *
	 * @spec openspec/changes/chat-engine-remains/specs/chat-ai/spec.md#requirement-the-retired-chat-engine-leaves-nothing-behind
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable(self::FEEDBACK_TABLE) === false) {
			return $schema;
		}

		$schema->dropTable(self::FEEDBACK_TABLE);

		return $schema;

	}//end changeTargetedSchema()
}//end class

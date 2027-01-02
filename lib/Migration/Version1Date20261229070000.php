<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Drops `openregister_messages` and `openregister_conversations`, the conversations of the
 * retired chat engine.
 *
 * Only the removed chat controllers and the chat service turn they called wrote or read them. Hermiq's migration window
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
 * Drops the chat message and conversation tables.
 *
 * @spec openspec/changes/chat-engine-remains/specs/chat-ai/spec.md#requirement-the-retired-chat-engine-leaves-nothing-behind
 */
class Version1Date20261229070000 extends TargetedMigrationStep {

	/**
	 * The tables this step drops, messages first because they point at their conversation.
	 */
	public const TABLES = ['openregister_messages', 'openregister_conversations'];

	/**
	 * Drop each table that is there.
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
		foreach (self::TABLES as $table) {
			if ($schema->hasTable($table) === true) {
				$schema->dropTable($table);
			}
		}

		return $schema;

	}//end changeTargetedSchema()
}//end class

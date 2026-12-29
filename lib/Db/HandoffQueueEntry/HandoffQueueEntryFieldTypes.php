<?php

/**
 * OpenRegister HandoffQueueEntryFieldTypes
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\HandoffQueueEntry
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

namespace OCA\OpenRegister\Db\HandoffQueueEntry;

use OCA\OpenRegister\Db\FieldTypesFile;

/**
 * The column types of a handoff queue entry, in registration order.
 *
 * @spec exclude handoff queue entry plumbing moved out of the entity, not a capability of its own
 */
final class HandoffQueueEntryFieldTypes {

	/**
	 * Field name to Nextcloud entity type, read from handoff-queue-entry-field-types.json beside this class.
	 *
	 * @return array<string, string> Field name => entity type, in registration order.
	 *
	 * @spec exclude entity plumbing: the column types moved out of the entity, not a capability of its own
	 */
	public static function types(): array {
		return FieldTypesFile::read(path: __DIR__ . '/handoff-queue-entry-field-types.json');
	}//end types()
}//end class

<?php

/**
 * OpenRegister AutomationRecordScope
 *
 * Which automation run records a read selects: kind, key prefix, schema and object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/automation-run-records/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * The record-selecting part of an {@see AutomationRecordFilter}. Empty strings mean "not filtered".
 *
 * @spec openspec/changes/automation-run-records/specs/notificatie-engine/spec.md
 */
final class AutomationRecordScope {

	/**
	 * Constructor.
	 *
	 * @param string $kind      The kind, or '' for both.
	 * @param string $keyPrefix The key prefix, or '' for any key.
	 * @param string $schema    The schema id, or ''.
	 * @param string $object    The object uuid, or ''.
	 *
	 * @spec openspec/changes/automation-run-records/specs/notificatie-engine/spec.md
	 */
	public function __construct(
		public readonly string $kind = '',
		public readonly string $keyPrefix = '',
		public readonly string $schema = '',
		public readonly string $object = '',
	) {
	}//end __construct()
}//end class

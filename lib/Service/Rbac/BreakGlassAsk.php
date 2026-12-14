<?php

/**
 * One request to use emergency access: who asks, for which verb, on which record.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * The caller, the record, its schema and the verb one break-glass check is about.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */
final class BreakGlassAsk {

	/**
	 * Constructor.
	 *
	 * @param string|null  $userId The caller.
	 * @param ObjectEntity $object The record.
	 * @param Schema|null  $schema Its schema.
	 * @param string       $verb   The verb asked for.
	 */
	public function __construct(
		public readonly ?string $userId,
		public readonly ObjectEntity $object,
		public readonly ?Schema $schema,
		public readonly string $verb,
	) {
	}//end __construct()
}//end class

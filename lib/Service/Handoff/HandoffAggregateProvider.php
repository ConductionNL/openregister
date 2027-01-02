<?php

/**
 * OpenRegister Handoff Aggregate Provider
 *
 * The provider an aggregate run delivers to: the schema implementing the target
 * kind, its register and its contract-to-property binding.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * The resolved provider of an aggregate handoff's kind.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
final class HandoffAggregateProvider {

	/**
	 * Constructor.
	 *
	 * @param Schema                $schema   The provider schema.
	 * @param Register              $register The provider's register.
	 * @param array<string, string> $fieldMap The provider's `{contractField: ownProperty}` binding.
	 */
	public function __construct(
		public readonly Schema $schema,
		public readonly Register $register,
		public readonly array $fieldMap,
	) {

	}//end __construct()
}//end class

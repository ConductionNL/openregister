<?php

/**
 * OpenRegister Handoff Aggregate Request
 *
 * Which aggregate handoff to run: the source register and schema, and the
 * declared handoff entry id.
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

/**
 * The source register, schema and handoff id of one aggregate run.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
final class HandoffAggregateRequest {

	/**
	 * Constructor.
	 *
	 * @param string $register  The source register slug or id.
	 * @param string $schema    The source schema slug or id.
	 * @param string $handoffId The declared handoff entry id.
	 */
	public function __construct(
		public readonly string $register,
		public readonly string $schema,
		public readonly string $handoffId,
	) {

	}//end __construct()
}//end class

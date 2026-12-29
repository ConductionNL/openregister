<?php

/**
 * ObjectInState — an object's data, read in one lifecycle state.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Lifecycle
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * The data the field rules are decided on, and the state they are decided for, which
 * need not be the state the data itself names (a save is judged in the state it leaves
 * or enters).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
final class ObjectInState {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $data  The object's data.
	 * @param string               $state The state to resolve the rules for.
	 */
	public function __construct(
		public readonly array $data,
		public readonly string $state,
	) {
	}//end __construct()
}//end class

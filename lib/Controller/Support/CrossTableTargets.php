<?php

/**
 * OpenRegister CrossTableTargets
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

/**
 * The registers and schemas a cross-table search spans, as the request named them.
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
final class CrossTableTargets {
	/**
	 * Construct the targets.
	 *
	 * @param array<int, mixed> $registers Register ids or slugs.
	 * @param array<int, mixed> $schemas   Schema ids or slugs.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly array $registers,
		public readonly array $schemas,
	) {
	}//end __construct()
}//end class

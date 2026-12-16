<?php

/**
 * A trusted internal run that read audited properties (D-3).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-12-05-sensitive-field-reveal-audit/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The process identity and the run, so the entries of one run are a set.
 *
 * @spec openspec/changes/archive/2026-12-05-sensitive-field-reveal-audit/specs/row-field-level-security/spec.md
 */
final class RevealingProcess {
	/**
	 * Name the process run.
	 *
	 * @param string $process The process identity.
	 * @param string $runId   The run.
	 */
	public function __construct(
		public readonly string $process,
		public readonly string $runId,
	) {
	}//end __construct()
}//end class

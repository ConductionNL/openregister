<?php

/**
 * OpenRegister log redaction terms
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BugReport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BugReport;

/**
 * The server-specific words a log message must not carry: the user ids and
 * display names it may mention, and the data directory.
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */
final class RedactionTerms {

	/**
	 * Constructor.
	 *
	 * @param list<string> $names         User ids and display names to replace
	 * @param string       $dataDirectory Absolute data directory; paths under it are replaced
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function __construct(
		public readonly array $names,
		public readonly string $dataDirectory,
	) {
	}//end __construct()
}//end class

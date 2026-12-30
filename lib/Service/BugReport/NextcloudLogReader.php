<?php

/**
 * OpenRegister Nextcloud log reader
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

use OCP\Log\IFileBased;
use OCP\Log\ILogFactory;

/**
 * Reads the newest entries of the Nextcloud log through Nextcloud's own file log
 * reader (ILogFactory 'file' writer, IFileBased::getEntries), which resolves the
 * configured `logfile` path and honours `loglevel`.
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */
class NextcloudLogReader {

	/**
	 * How many of the newest entries are scanned per request. The reader walks the
	 * file backwards, so this bounds the cost of one call.
	 */
	public const SCAN_WINDOW = 500;

	/**
	 * Constructor.
	 *
	 * @param ILogFactory $logFactory Builds Nextcloud's file log writer
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function __construct(
		private readonly ILogFactory $logFactory,
	) {
	}//end __construct()

	/**
	 * The newest log entries, newest first.
	 *
	 * @return list<array<string, mixed>> The decoded entries; empty when there is no readable log file
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function newestEntries(): array {
		$writer = $this->logFactory->get('file');
		if (($writer instanceof IFileBased) === false || is_readable($writer->getLogFilePath()) === false) {
			return [];
		}

		$entries = $writer->getEntries(self::SCAN_WINDOW);
		$rows    = array_map(static fn (mixed $entry): mixed => json_decode((string)json_encode($entry), true), $entries);

		return array_values(array_filter($rows, 'is_array'));
	}//end newestEntries()
}//end class

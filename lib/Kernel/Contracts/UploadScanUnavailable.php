<?php
/**
 * UploadScanUnavailable: the 503 refusal of an upload no malware scan could be made of
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use RuntimeException;

/**
 * Refuses an upload no malware scan could be made of: 503, naming files_antivirus.
 *
 * NO SCAN, NO UPLOAD (decision D6). An upload path with no scan wired throws
 * this rather than writing unscanned; the scan itself answers with the same
 * body when files_antivirus is absent or its scanner fails.
 *
 * @spec openspec/changes/upload-malware-scan/specs/file-actions/spec.md#requirement-every-upload-is-scanned-by-files_antivirus-and-without-it-nothing-is-accepted-req-ums-001
 */
final class UploadScanUnavailable extends RuntimeException implements UploadRefusalInterface {

	/**
	 * The app that scans.
	 */
	public const APP = 'files_antivirus';

	/**
	 * The response body of every 503 the malware scan gives.
	 */
	public const BODY = [
		'error' => 'malware-scan-unavailable',
		'app' => self::APP,
		'message' => 'Uploads are refused until ' . self::APP
			. ' is installed, enabled and has a working scanner configured. An administrator can do this under Apps and Settings > Security.',
	];

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(message: self::BODY['message']);
	}//end __construct()

	/**
	 * The HTTP status to answer with: 503.
	 *
	 * @return int
	 */
	public function status(): int {
		return 503;
	}//end status()

	/**
	 * The response body.
	 *
	 * @return array<string, mixed>
	 */
	public function body(): array {
		return self::BODY;
	}//end body()
}//end class

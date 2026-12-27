<?php
/**
 * UploadCeilingInterface: the upload size the running PHP configuration allows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The upload ceiling Core's capabilities document reports. The hardening
 * report (Compliance) shows the same number through this port, so it does
 * not name the capabilities service.
 *
 * @spec openspec/specs/api-surface-governance/spec.md
 */
interface UploadCeilingInterface {

	/**
	 * The upload ceiling in bytes: the smaller of `upload_max_filesize` and `post_max_size`.
	 *
	 * @return int|null The ceiling, or null when neither directive bounds it.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md
	 */
	public function uploadCeilingBytes(): int|null;
}//end interface

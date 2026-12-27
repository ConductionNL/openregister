<?php
/**
 * UploadCeilingInterface: the upload size the server actually accepts.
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
 * What the hardening report (Compliance) reads from Core's API capabilities.
 *
 * Core's ApiCapabilitiesService implements it and is bound to it in Core's
 * service map.
 *
 * @spec openspec/specs/api-surface-governance/spec.md
 */
interface UploadCeilingInterface {

	/**
	 * The smaller of `upload_max_filesize` and `post_max_size`.
	 *
	 * @return int|null The ceiling in bytes, or null when neither directive bounds it.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md
	 */
	public function uploadCeilingBytes(): int|null;
}//end interface

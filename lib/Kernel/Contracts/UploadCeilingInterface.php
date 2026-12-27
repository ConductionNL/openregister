<?php
/**
 * UploadCeilingInterface: the upload ceiling the instance's PHP settings impose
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

/**
 * The largest upload the instance accepts, as the API surface reports it.
 *
 * File handling caps a URL fetch with it and the hardening report checks it
 * against its floor; the API surface implements it over PHP's directives.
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

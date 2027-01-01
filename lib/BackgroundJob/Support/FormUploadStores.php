<?php

/**
 * OpenRegister form upload stores
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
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

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Service\Form\FormIdempotencyStoreInterface;
use OCA\OpenRegister\Service\Form\FormUploadStoreInterface;

/**
 * The upload tokens and remembered submit answers a form upload purge clears.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
 */
final class FormUploadStores {
	/**
	 * Bundle the services.
	 *
	 * @param FormUploadStoreInterface      $uploads The upload tokens.
	 * @param FormIdempotencyStoreInterface $keys    The remembered submit answers.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	public function __construct(
		public readonly FormUploadStoreInterface $uploads,
		public readonly FormIdempotencyStoreInterface $keys,
	) {
	}//end __construct()
}//end class

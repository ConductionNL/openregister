<?php

/**
 * RegisterDocumentsInterface: an app's register document, as the configuration import reads it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * The register document Configuration's app import runner reads.
 *
 * The app host implements it in RegisterDocumentLoader and binds this port in
 * its own map, so the import side reads a leaf app's register document
 * without naming an app host class.
 */
interface RegisterDocumentsInterface {

	/**
	 * The leaf app's register document: the base file plus its register.d fragments.
	 *
	 * @param string $appId The leaf app whose register document is read.
	 *
	 * @return array{0: array<string, mixed>|null, 1: string, 2?: bool} `[$data, $version, $complete]`;
	 *                                                                  `$data` is `null` when no
	 *                                                                  register JSON was found;
	 *                                                                  `$complete` is false when a
	 *                                                                  fragment was skipped.
	 */
	public function load(string $appId): array;
}//end interface

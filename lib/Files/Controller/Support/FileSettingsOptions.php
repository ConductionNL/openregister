<?php

/**
 * OpenRegister file settings options
 *
 * The file settings' optional collaborators: the document store and the malware scan state.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\DocumentStoreInterface;
use OCA\OpenRegister\Service\File\MalwareScanState;

/**
 * The file settings' optional collaborators: the document store and the malware scan state.
 *
 * Both are optional and each adds one block to the file settings when present, so they sit in
 * one value object and FileSettingsControllerServices keeps four parameters.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final readonly class FileSettingsOptions {
	/**
	 * Bundle the optional collaborators.
	 *
	 * @param DocumentStoreInterface|null $documentStore    Where the documents live; null leaves it out of the file settings.
	 * @param MalwareScanState|null       $malwareScanState Whether uploads can be scanned for malware (upload-malware-scan).
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public ?DocumentStoreInterface $documentStore = null,
		public ?MalwareScanState $malwareScanState = null,
	) {
	}//end __construct()
}//end class

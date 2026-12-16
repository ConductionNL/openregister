<?php

/**
 * Where an upload session and its parts are kept, and how long they live.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Db\UploadSessionMapper;
use OCA\OpenRegister\Kernel\Contracts\UploadSettingsReaderInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\AppData\IAppDataFactory;

/**
 * Bundles the sessions table, the app data store the parts live in, the part size and lifetime, and the clock.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
 */
final class ChunkedUploadStorage {

	/**
	 * Bundle the stores.
	 *
	 * @param UploadSessionMapper           $sessions       The sessions table.
	 * @param IAppDataFactory               $appDataFactory The app data store's factory.
	 * @param UploadSettingsReaderInterface $settings       The part size and session lifetime.
	 * @param ITimeFactory                  $clock          The time.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
	 */
	public function __construct(
		public readonly UploadSessionMapper $sessions,
		public readonly IAppDataFactory $appDataFactory,
		public readonly UploadSettingsReaderInterface $settings,
		public readonly ITimeFactory $clock,
	) {
	}//end __construct()
}//end class

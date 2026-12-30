<?php

/**
 * The collaborators FolderManagementHandler needs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * The required collaborators of FolderManagementHandler, as one readonly bundle.
 *
 * It holds them as four smaller bundles (the file tree, the record mappers, the caller and the
 * signals); the handler and its helpers read a collaborator through its bundle, for example
 * `$services->signals->logger`, so this class names only the four bundles.
 *
 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-006
 */
final readonly class FolderManagementHandlerServices {
	/**
	 * Bundle the collaborators.
	 *
	 * @param FolderTree          $tree    The root folder and the mount cache.
	 * @param FolderRecordMappers $records The object and register mappers and the folder recorder.
	 * @param FolderCaller        $caller  The user session and the group manager.
	 * @param FolderSignals       $signals The logger and the event dispatcher.
	 */
	public function __construct(
		public FolderTree $tree,
		public FolderRecordMappers $records,
		public FolderCaller $caller,
		public FolderSignals $signals,
	) {
	}//end __construct()
}//end class

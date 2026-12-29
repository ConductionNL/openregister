<?php

/**
 * Where FolderManagementHandler reports to: the logger and the event dispatcher.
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

use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;

/**
 * Where FolderManagementHandler reports to: the logger and the event dispatcher.
 *
 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-006
 */
final readonly class FolderSignals {
	/**
	 * Bundle the collaborators.
	 *
	 * @param LoggerInterface  $logger          Logger for logging operations.
	 * @param IEventDispatcher $eventDispatcher Announces a refused folder bind (FolderAccessDeniedEvent).
	 */
	public function __construct(
		public LoggerInterface $logger,
		public IEventDispatcher $eventDispatcher,
	) {
	}//end __construct()
}//end class

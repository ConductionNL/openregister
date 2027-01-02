<?php

/**
 * DocumentShareTagAccess
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCP\Share\IManager as IShareManager;
use OCP\SystemTag\ISystemTagObjectMapper;

/**
 * The share manager and system tag mapper a document store move carries a file's shares and tags with.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class DocumentShareTagAccess {

	/**
	 * Constructor.
	 *
	 * @param IShareManager          $shares Reads and recreates shares.
	 * @param ISystemTagObjectMapper $tags   Reads and copies system tags.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly IShareManager $shares,
		public readonly ISystemTagObjectMapper $tags,
	) {
	}//end __construct()
}//end class

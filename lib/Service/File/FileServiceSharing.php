<?php

/**
 * FileServiceSharing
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

use OCA\OpenRegister\Kernel\Contracts\Files\ShareLinkUrlInterface;
use OCA\OpenRegister\Service\Anonymisation\RedactionReviewGate;

/**
 * What the file service needs to hand a file out: the share link builder and
 * the gate that refuses anonymised output a person has not checked.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class FileServiceSharing {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ShareLinkUrlInterface    $shareUrls  Share link builder
	 * @param RedactionReviewGate|null $reviewGate Refuses anonymised output a person has not checked;
	 *                                             null only where no container builds the service.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly ShareLinkUrlInterface $shareUrls,
		public readonly ?RedactionReviewGate $reviewGate = null,
	) {
	}//end __construct()
}//end class

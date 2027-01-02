<?php

/**
 * OpenRegister Image Redaction Bookkeeping
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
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

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Files\Db\AnonymisationLogMapper;
use OCA\OpenRegister\Kernel\Contracts\EntityOrganisationResolverInterface;

/**
 * The optional bookkeeping around a detection: the run log and the organisation of a new entity.
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */
final readonly class ImageRedactionBookkeeping {

	/**
	 * Bundle the optional stores.
	 *
	 * @param AnonymisationLogMapper|null              $runs               Where detection runs are recorded; none records nothing.
	 * @param EntityOrganisationResolverInterface|null $entityOrganisation The organisation a new entity belongs to.
	 */
	public function __construct(
		public ?AnonymisationLogMapper $runs = null,
		public ?EntityOrganisationResolverInterface $entityOrganisation = null,
	) {
	}//end __construct()
}//end class

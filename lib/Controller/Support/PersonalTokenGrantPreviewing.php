<?php

/**
 * OpenRegister PersonalTokenGrantsController: previewing a grant on one object
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Rbac\AccessReviewGateInterface;
use OCA\OpenRegister\Service\Rbac\TokenGrantPreview;

/**
 * Reads the object a preview is asked about and answers what a grant would allow on it.
 *
 * Each collaborator is optional: without one, the preview answers not found.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class PersonalTokenGrantPreviewing {
	/**
	 * Bundle the services.
	 *
	 * @param AccessReviewGateInterface|null $gate    Reads the object a preview is asked about, as the caller.
	 * @param SchemaMapperInterface|null     $schemas The schema of that object.
	 * @param TokenGrantPreview|null         $preview Answers the preview.
	 */
	public function __construct(
		public readonly ?AccessReviewGateInterface $gate = null,
		public readonly ?SchemaMapperInterface $schemas = null,
		public readonly ?TokenGrantPreview $preview = null,
	) {
	}//end __construct()
}//end class

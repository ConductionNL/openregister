<?php

/**
 * OpenRegister access link reader sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\Sharing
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

namespace OCA\OpenRegister\Files\Service\Sharing;

use OCA\OpenRegister\Kernel\Contracts\DraftPreviewInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkSubjectInterface;
use OCP\IUserManager;

/**
 * What an access link reader reads: the object path, the subject parser, the minting accounts and the drafts.
 *
 * @spec openspec/specs/public-access-links/spec.md
 */
final class AccessLinkReaderSources {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ObjectOperationsInterface  $objects  The object read path.
	 * @param AccessLinkSubjectInterface $subjects Reads which object a subject names.
	 * @param IUserManager|null          $users    Resolves the account that minted a view link; without it a view link serves nothing.
	 * @param DraftPreviewInterface|null $drafts   Resolves the draft a preview link opens; without it a preview link serves nothing.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function __construct(
		public readonly ObjectOperationsInterface $objects,
		public readonly AccessLinkSubjectInterface $subjects,
		public readonly ?IUserManager $users = null,
		public readonly ?DraftPreviewInterface $drafts = null,
	) {
	}//end __construct()
}//end class

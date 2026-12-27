<?php

/**
 * AccessLinkServiceInterface: what callers outside the component use of AccessLinkService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkMinterInterface;

/**
 * The access link operations the access link endpoints call.
 *
 * Declares only what callers outside the component use; the rest of the
 * class stays its own.
 *
 * The methods live in three role interfaces; a caller that needs one role can depend on that role alone.
 */
interface AccessLinkServiceInterface extends
	AccessLinkMinterInterface,
	AccessLinkReaderInterface,
	AccessLinkManagementInterface,
	AccessLinkUsageInterface {

	/**
	 * The audit action written when a link serves its subject.
	 *
	 * @var string
	 */
	public const ACT_READ = 'accesslink.read';

	/**
	 * The audit action written when a link leaves a comment.
	 *
	 * @var string
	 */
	public const ACT_COMMENT = 'accesslink.comment';

	/**
	 * The audit action written when a link adds a file.
	 *
	 * @var string
	 */
	public const ACT_UPLOAD = 'accesslink.upload';

	/**
	 * The audit action written when a link changes its object through its journey.
	 *
	 * @var string
	 */
	public const ACT_EDIT = 'accesslink.edit';

	/**
	 * The brute-force throttler action of the access-link surface.
	 *
	 * Owned here, beside the surface it throttles; the hardening report reads
	 * the same value through ThrottledSurfacesInterface::ACCESS_LINK.
	 *
	 * @var string
	 */
	public const THROTTLE_ACTION = 'openregister_access_link';
}//end interface

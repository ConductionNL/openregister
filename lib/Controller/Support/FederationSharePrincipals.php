<?php

/**
 * OpenRegister federation share principals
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\SharedObjectPropertiesInterface;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;

/**
 * The rules of the creator and the recipient of a federated share.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
 */
final class FederationSharePrincipals {
	/**
	 * Bundle the services.
	 *
	 * @param SharedObjectPropertiesInterface $creatorProperties Keeps an object-scope share to the properties its creator may read.
	 * @param RemoteRecipientGate             $remoteRecipients  Judges the share's recipient by the deny rules, as one more principal.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	public function __construct(
		public readonly SharedObjectPropertiesInterface $creatorProperties,
		public readonly RemoteRecipientGate $remoteRecipients,
	) {
	}//end __construct()
}//end class

<?php

/**
 * OpenRegister federation controller services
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

use OCA\OpenRegister\Db\FederatedShareMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SharedObjectPropertiesInterface;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCA\OpenRegister\Service\FederationShareServiceInterface;
use OCP\Security\Bruteforce\IThrottler;

/**
 * The services of the federation API.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
 */
final class FederationControllerServices {

	/**
	 * Federated-share persistence.
	 *
	 * @var FederatedShareMapperInterface
	 */
	public readonly FederatedShareMapperInterface $shareMapper;

	/**
	 * Share management (list/create/revoke).
	 *
	 * @var FederationShareServiceInterface
	 */
	public readonly FederationShareServiceInterface $shareService;

	/**
	 * Object read service.
	 *
	 * @var ObjectOperationsInterface
	 */
	public readonly ObjectOperationsInterface $objectService;

	/**
	 * Brute-force throttler for rejected tokens.
	 *
	 * @var IThrottler
	 */
	public readonly IThrottler $throttler;

	/**
	 * Keeps an object-scope share to the properties its creator may read.
	 *
	 * @var SharedObjectPropertiesInterface
	 */
	public readonly SharedObjectPropertiesInterface $creatorProperties;

	/**
	 * Judges the share's recipient by the deny rules, as one more principal.
	 *
	 * @var RemoteRecipientGate
	 */
	public readonly RemoteRecipientGate $remoteRecipients;

	/**
	 * Bundle the services.
	 *
	 * @param FederationShares      $shares The share store, management and the objects.
	 * @param FederationShareLimits $limits The throttler and the creator and recipient rules.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	public function __construct(FederationShares $shares, FederationShareLimits $limits) {
		$this->shareMapper       = $shares->store->shareMapper;
		$this->shareService      = $shares->store->shareService;
		$this->objectService     = $shares->objectService;
		$this->throttler         = $limits->throttler;
		$this->creatorProperties = $limits->principals->creatorProperties;
		$this->remoteRecipients  = $limits->principals->remoteRecipients;
	}//end __construct()
}//end class

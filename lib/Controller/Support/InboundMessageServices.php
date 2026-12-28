<?php

/**
 * OpenRegister inbound message services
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

use OCA\OpenRegister\Files\Service\File\FileReadScope;
use OCA\OpenRegister\Files\Service\InboundMessage\InboundMessageView;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * The services of the inbound message viewer API.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
 */
final class InboundMessageServices {

	/**
	 * The message as the viewer shows it.
	 *
	 * @var InboundMessageView
	 */
	public readonly InboundMessageView $view;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	public readonly LoggerInterface $logger;

	/**
	 * The reader.
	 *
	 * @var IUserSession
	 */
	public readonly IUserSession $userSession;

	/**
	 * Root folder for the per-user file access check.
	 *
	 * @var IRootFolder
	 */
	public readonly IRootFolder $rootFolder;

	/**
	 * The object read rule for an object's file.
	 *
	 * @var FileReadScope|null
	 */
	public readonly ?FileReadScope $fileReadScope;

	/**
	 * Bundle the services.
	 *
	 * @param InboundMessageViewing $viewing The message view and its logger.
	 * @param InboundMessageAccess  $access  The reader's file access.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 */
	public function __construct(InboundMessageViewing $viewing, InboundMessageAccess $access) {
		$this->view          = $viewing->view;
		$this->logger        = $viewing->logger;
		$this->userSession   = $access->reader->userSession;
		$this->rootFolder    = $access->reader->rootFolder;
		$this->fileReadScope = $access->fileReadScope;
	}//end __construct()
}//end class

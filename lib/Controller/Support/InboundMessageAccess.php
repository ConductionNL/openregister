<?php

/**
 * OpenRegister inbound message access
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

/**
 * What the inbound message viewer checks before it reads a file.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
 */
final class InboundMessageAccess {
	/**
	 * Bundle the services.
	 *
	 * @param InboundMessageReader $reader        The reader and the root folder.
	 * @param FileReadScope|null   $fileReadScope The object read rule for an object's file.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 */
	public function __construct(
		public readonly InboundMessageReader $reader,
		public readonly ?FileReadScope $fileReadScope = null,
	) {
	}//end __construct()
}//end class

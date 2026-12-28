<?php

/**
 * HeldReferences: a message's file and how many remote references the reader saw held in it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\InboundMessage
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\InboundMessage;

/**
 * The message a reader allows remote references for, and the count the audit line records.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
 */
final readonly class HeldReferences {
	/**
	 * Hold the file and the count.
	 *
	 * @param int $fileId The message's file.
	 * @param int $held   How many remote references the reader saw held.
	 */
	public function __construct(
		public int $fileId,
		public int $held,
	) {
	}//end __construct()
}//end class

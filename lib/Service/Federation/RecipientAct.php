<?php

/**
 * One act a federated recipient asks for: a verb on an object.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Federation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/federation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Federation;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The object and the verb the {@see RemoteRecipientGate} judges for a share's recipient.
 *
 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
 */
final class RecipientAct {

	/**
	 * A verb on an object.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $verb   The verb, `read` for a serve.
	 */
	public function __construct(
		public readonly ObjectEntity $object,
		public readonly string $verb,
	) {
	}//end __construct()
}//end class

<?php

/**
 * What an extend-references step extends, and as whom: the fields and the acting identity.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCP\IUser;

/**
 * The configured field paths of one extend-references run, and the identity whose rights bound the reads.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */
final class ExtendReferenceScope
{

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $properties The field paths to extend.
	 * @param IUser              $owner      The acting identity.
	 */
	public function __construct(
		public readonly array $properties,
		public readonly IUser $owner,
	) {
	}//end __construct()
}//end class

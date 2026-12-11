<?php

/**
 * OpenRegister erasure destruction steps
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr\Erasure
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

namespace OCA\OpenRegister\Service\Gdpr\Erasure;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;

/**
 * The steps an erasure destroy walks through once the guard has let it pass.
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
 */
final class ErasureDestructionSteps {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ErasureSchemaResolver      $schemas     Schema resolution for the destruction scope.
	 * @param ObjectDestructionInterface $destruction What goes with the object, and the record that outlives it.
	 * @param ObjectWriterInterface      $objects     The final delete.
	 */
	public function __construct(
		public readonly ErasureSchemaResolver $schemas,
		public readonly ObjectDestructionInterface $destruction,
		public readonly ObjectWriterInterface $objects,
	) {
	}//end __construct()
}//end class

<?php

/**
 * OpenRegister related retention work
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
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

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * What a related retention recalculation needs: its inputs and the object operations it saves
 * through.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class RelatedRetentionWork {
	/**
	 * Bundle the services.
	 *
	 * @param RelatedRetentionInputs    $inputs  The dependant lookup and the retention rules.
	 * @param ObjectOperationsInterface $objects Saves the recalculated objects.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly RelatedRetentionInputs $inputs,
		public readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()
}//end class

<?php

/**
 * Who a deletion acts for and what it may reach.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * The acting user of one deletion and the objects it may change, the part of
 * {@see DeletionOptions} that comes from the caller rather than the deletion.
 * The defaults are the session user and no limit.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class DeletionCaller {

	/**
	 * Constructor.
	 *
	 * @param string|null   $actingUserId The user the delete acts for; null resolves the session user.
	 * @param \Closure|null $reach        Whether the delete may change an object it reaches, by uuid; null for no limit.
	 */
	public function __construct(
		public readonly ?string $actingUserId=null,
		public readonly ?\Closure $reach=null,
	) {
	}//end __construct()
}//end class

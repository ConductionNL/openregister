<?php

/**
 * OpenRegister ResourceWrite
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

/**
 * The write a plain resource controller attempted: which resource, and what it tried to do with it.
 *
 * @spec openspec/specs/api-test-coverage/spec.md#requirement-newman-collection-per-api-resource-group-with-full-crud-lifecycle
 */
final class ResourceWrite {

	/**
	 * Constructor.
	 *
	 * @param string $noun The resource, capitalised ("Agent").
	 * @param string $verb The write ("update").
	 */
	public function __construct(
		public readonly string $noun,
		public readonly string $verb,
	) {
	}//end __construct()

	/**
	 * The message for an id that does not exist: "Agent not found".
	 *
	 * @return string The message.
	 *
	 * @spec openspec/specs/api-test-coverage/spec.md#requirement-newman-collection-per-api-resource-group-with-full-crud-lifecycle
	 */
	public function notFound(): string {
		return $this->noun.' not found';
	}//end notFound()

	/**
	 * The message for any other failure: "Failed to update agent".
	 *
	 * @return string The message.
	 *
	 * @spec openspec/specs/api-test-coverage/spec.md#requirement-newman-collection-per-api-resource-group-with-full-crud-lifecycle
	 */
	public function failed(): string {
		return 'Failed to '.$this->verb.' '.strtolower($this->noun);
	}//end failed()
}//end class

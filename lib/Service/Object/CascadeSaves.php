<?php

/**
 * OpenRegister Cascade Saves
 *
 * The save-handler side of a cascade: creates one nested object and reads the
 * URL generator the save handler hands the schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use ReflectionClass;

/**
 * Reads what the cascade needs from the save handler.
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */
final class CascadeSaves {

	/**
	 * Constructor.
	 *
	 * @param SaveObjectWriterInterface $saveHandler The save handler the cascade reads from.
	 */
	public function __construct(
		private readonly SaveObjectWriterInterface $saveHandler,
	) {
	}//end __construct()

	/**
	 * The URL generator the schema object needs, read from the save handler.
	 *
	 * @return mixed The save handler's URL generator.
	 */
	public function urlGenerator(): mixed {
		return (new ReflectionClass($this->saveHandler))->getProperty('urlGenerator')->getValue($this->saveHandler);
	}//end urlGenerator()
}//end class

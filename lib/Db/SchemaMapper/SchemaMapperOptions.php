<?php

/**
 * OpenRegister SchemaMapperOptions
 *
 * The SchemaMapper's optional collaborators: the cache factory and the declaration checks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\SchemaMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/register-slug-resolution/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema\DeclarationChecks;
use OCP\ICacheFactory;

/**
 * The SchemaMapper's optional collaborators: the cache factory and the declaration checks.
 *
 * Both are optional and travel together from the wiring, so they sit in one value object and
 * SchemaMapperServices keeps four parameters.
 *
 * @spec openspec/specs/register-slug-resolution/spec.md
 */
final readonly class SchemaMapperOptions {
	/**
	 * Bundle the optional collaborators.
	 *
	 * @param ICacheFactory|null     $cacheFactory Builds the cross-request row cache; null reads full rows every time.
	 * @param DeclarationChecks|null $checks       The configuration check's calendar date check (Processes)
	 *                                             and shacl slice body check; null checks only the blocks' shape.
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	public function __construct(
		public ?ICacheFactory $cacheFactory = null,
		public ?DeclarationChecks $checks = null,
	) {
	}//end __construct()
}//end class

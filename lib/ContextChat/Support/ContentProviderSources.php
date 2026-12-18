<?php

/**
 * OpenRegister content provider sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category ContextChat
 * @package  OCA\OpenRegister\ContextChat\Support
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

namespace OCA\OpenRegister\ContextChat\Support;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;

/**
 * The schema, register and magic-table lookups the Context Chat provider reads objects through.
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */
final readonly class ContentProviderSources {
	/**
	 * Schema lookup.
	 *
	 * @var SchemaMapperInterface
	 */
	public SchemaMapperInterface $schemaMapper;

	/**
	 * Register lookup.
	 *
	 * @var RegisterMapperInterface
	 */
	public RegisterMapperInterface $registerMapper;

	/**
	 * Magic-table lookups, through Core's tables port.
	 *
	 * @var ObjectTablesInterface
	 */
	public ObjectTablesInterface $magicMapper;

	/**
	 * Take the lookups from the schema catalog.
	 *
	 * @param RegisterSchemaCatalogInterface $catalog The register, schema and magic-table mappers.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	public function __construct(RegisterSchemaCatalogInterface $catalog) {
		$this->schemaMapper = $catalog->schemas();
		$this->registerMapper = $catalog->registers();
		$this->magicMapper = $catalog->tables();
	}//end __construct()
}//end class

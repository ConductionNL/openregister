<?php
/**
 * RegisterSchemaCatalogInterface: the register, schema and magic-table mappers, as a caller outside Core reads them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * The three mappers injected together: registers, schemas and their magic tables.
 *
 * Core's Db/SchemaCatalogInterface extends this port, so it resolves to the
 * same LazySchemaCatalog; callers in other areas type against this one.
 *
 * @spec exclude ADR-011 constructor aggregate, container plumbing with no behaviour of its own
 */
interface RegisterSchemaCatalogInterface {

	/**
	 * The register mapper.
	 *
	 * @return RegisterMapperInterface The mapper.
	 *
	 * @spec exclude ADR-011 constructor aggregate, container plumbing with no behaviour of its own
	 */
	public function registers(): RegisterMapperInterface;

	/**
	 * The schema mapper.
	 *
	 * @return SchemaMapperInterface The mapper.
	 *
	 * @spec exclude ADR-011 constructor aggregate, container plumbing with no behaviour of its own
	 */
	public function schemas(): SchemaMapperInterface;

	/**
	 * The magic-table mapper.
	 *
	 * @return MagicMapperInterface The mapper.
	 *
	 * @spec exclude ADR-011 constructor aggregate, container plumbing with no behaviour of its own
	 */
	public function tables(): MagicMapperInterface;
}//end interface

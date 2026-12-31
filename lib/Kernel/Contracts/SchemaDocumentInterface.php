<?php
/**
 * SchemaDocumentInterface: a Schema rendered as its JSON Schema document for the API.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use OCP\IURLGenerator;
use stdClass;

/**
 * Renders a schema as its JSON Schema document, as an object or an array. One role of SchemaInterface,
 * which extends it, implemented by \OCA\OpenRegister\Db\Schema.
 */
interface SchemaDocumentInterface {

	/**
	 * Converts schema to an object representation
	 *
	 * Creates a standard object representation of the schema for API use
	 *
	 * @param IURLGenerator $urlGenerator The URL generator for URLs in the schema
	 *
	 * @return stdClass A standard object representation of the schema
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 */
	public function getSchemaObject(IURLGenerator $urlGenerator): stdClass;

	/**
	 * The schema object as an associative array, rendered once per distinct schema content.
	 *
	 * @param IURLGenerator $urlGenerator The URL generator for URLs in the schema
	 *
	 * @return array<string, mixed> The schema document.
	 */
	public function getSchemaArray(IURLGenerator $urlGenerator): array;
}//end interface

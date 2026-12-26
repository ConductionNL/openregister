<?php

/**
 * OpenRegister Schema Import — ObjecttypeSelection.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Objecttypen
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Objecttypen;

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * What is imported: the provider, the objecttype, the chosen version and the reference.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
 */
final class ObjecttypeSelection {

	/**
	 * The provider.
	 *
	 * @var SchemaProvider
	 */
	public readonly SchemaProvider $provider;

	/**
	 * The objecttype record.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $objecttype;

	/**
	 * The chosen version record, with its `jsonSchema`.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $version;

	/**
	 * The reference imported.
	 *
	 * @var ObjecttypeReference
	 */
	public readonly ObjecttypeReference $reference;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record provider, objecttype, version and reference.
	 */
	public function __construct(array $record) {
		$this->provider   = $record['provider'];
		$this->objecttype = $record['objecttype'];
		$this->version    = $record['version'];
		$this->reference  = $record['reference'];
	}//end __construct()

}//end class

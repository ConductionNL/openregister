<?php

/**
 * A schema's identity and provenance columns: names, version, owner, classification and timestamps.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

use DateTime;

/**
 * A schema's identity and provenance columns: names, version, owner, classification and timestamps.
 *
 * The properties stay Schema columns: Nextcloud's Entity reads and writes them through
 * its magic accessors, which see a trait's properties as the class's own.
 */
trait SchemaIdentityFields {
	/**
	 * Unique identifier for the schema
	 *
	 * @var string|null Unique identifier for the schema
	 */
	protected ?string $uuid = null;

	/**
	 * URI of the schema
	 *
	 * @var string|null URI of the schema
	 */
	protected ?string $uri = null;

	/**
	 * Slug of the schema
	 *
	 * @var string|null Slug of the schema
	 */
	protected ?string $slug = null;

	/**
	 * Title of the schema
	 *
	 * @var string|null Title of the schema
	 */
	protected ?string $title = null;

	/**
	 * Description of the schema
	 *
	 * @var string|null Description of the schema
	 */
	protected ?string $description = null;

	/**
	 * Version of the schema
	 *
	 * @var string|null Version of the schema
	 */
	protected ?string $version = null;

	/**
	 * Summary of the schema
	 *
	 * @var string|null Summary of the schema
	 */
	protected ?string $summary = null;

	/**
	 * The icon for the schema from Material Design Icons
	 *
	 * @var string|null The icon reference from https://pictogrammers.com/library/mdi/
	 */
	protected ?string $icon = null;

	/**
	 * Source of the schema
	 *
	 * @var string|null Source of the schema
	 */
	protected ?string $source = null;

	/**
	 * The Nextcloud user that owns this schema
	 *
	 * @var string|null The Nextcloud user that owns this schema
	 */
	protected ?string $owner = null;

	/**
	 * The application name
	 *
	 * @var string|null The application name
	 */
	protected ?string $application = null;

	/**
	 * Organisation UUID this schema belongs to (for multi-tenancy)
	 *
	 * @var string|null Organisation UUID this schema belongs to
	 */
	protected ?string $organisation = null;

	/**
	 * The data classification of this record type: open, internal,
	 * confidential or strictly-confidential. Descriptive only: it never
	 * changes who may read the schema or its objects.
	 *
	 * @var string|null The classification, or null when unset
	 */
	protected ?string $classification = null;

	/**
	 * Data catalogue metadata: maintainer, contact, sourceSystem,
	 * updateFrequency, documentationUrl and labels.
	 *
	 * @var array|null The catalogue block, or null when unset
	 */
	protected ?array $catalogue = null;

	/**
	 * Creation timestamp
	 *
	 * @var DateTime|null Creation timestamp
	 */
	protected ?DateTime $created = null;

	/**
	 * Last update timestamp
	 *
	 * @var DateTime|null Last update timestamp
	 */
	protected ?DateTime $updated = null;

	/**
	 * Deletion timestamp
	 *
	 * @var DateTime|null Deletion timestamp
	 */
	protected ?DateTime $deleted = null;
}//end trait

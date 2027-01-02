<?php

/**
 * OpenRegister OrganisationQuotaFields
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Organisation;

/**
 * The quota columns of an organisation: storage, bandwidth, requests, members and objects.
 *
 * Organisation uses this trait, so Nextcloud's Entity sees these as the entity's own
 * properties and their getters and setters work as before.
 *
 * @spec exclude organisation plumbing moved out of the entity, not a capability of its own
 */
trait OrganisationQuotaFields {

	/**
	 * Storage quota allocated to this organisation in bytes
	 * NULL = unlimited storage
	 *
	 * @var integer|null Storage quota in bytes
	 */
	protected ?int $storageQuota = null;

	/**
	 * Bandwidth/traffic quota allocated to this organisation in bytes per month
	 * NULL = unlimited bandwidth
	 *
	 * @var integer|null Bandwidth quota in bytes per month
	 */
	protected ?int $bandwidthQuota = null;

	/**
	 * API request quota allocated to this organisation per day
	 * NULL = unlimited API requests
	 *
	 * @var integer|null API request quota per day
	 */
	protected ?int $requestQuota = null;

	/**
	 * How many members the organisation may have; NULL = no limit.
	 *
	 * @var integer|null User quota
	 */
	protected ?int $userQuota = null;

	/**
	 * How many live objects the organisation may hold, of the schema
	 * `objectQuotaSchema` names (every schema when it names none); NULL = no limit.
	 *
	 * @var integer|null Object quota
	 */
	protected ?int $objectQuota = null;

	/**
	 * The slug of the schema the object quota counts, such as `case`; NULL counts every schema.
	 *
	 * @var string|null Object quota schema slug
	 */
	protected ?string $objectQuotaSchema = null;
}//end trait

<?php

/**
 * OpenRegister TenantUsage Entity
 *
 * Tracks per-organisation resource usage (requests, bandwidth, storage)
 * for quota enforcement and dashboard display.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * TenantUsage Entity
 *
 * Records resource usage per organisation per hourly period.
 *
 * @package OCA\OpenRegister\Db
 *
 * @method string getOrganisationUuid()
 * @method void setOrganisationUuid(string $organisationUuid)
 * @method DateTime getPeriod()
 * @method void setPeriod(DateTime $period)
 * @method int getRequestCount()
 * @method void setRequestCount(int $requestCount)
 * @method int getBandwidthBytes()
 * @method void setBandwidthBytes(int $bandwidthBytes)
 * @method int getStorageBytes()
 * @method void setStorageBytes(int $storageBytes)
 * @method DateTime|null getCreated()
 * @method void setCreated(?DateTime $created)
 * @method DateTime|null getUpdated()
 * @method void setUpdated(?DateTime $updated)
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class TenantUsage extends Entity implements JsonSerializable {

	/**
	 * The serialised fields, in response order; dates are served as ISO 8601.
	 *
	 * @var list<string>
	 */
	private const JSON_FIELDS = [
		'id',
		'organisationUuid',
		'period',
		'requestCount',
		'bandwidthBytes',
		'storageBytes',
		'created',
		'updated',
	];

	/**
	 * Organisation UUID.
	 *
	 * @var string Organisation UUID
	 */
	protected string $organisationUuid = '';

	/**
	 * Usage period (hourly bucket).
	 *
	 * @var DateTime Usage period (hourly bucket)
	 */
	protected ?DateTime $period = null;

	/**
	 * Number of API requests.
	 *
	 * @var integer Number of API requests
	 */
	protected int $requestCount = 0;

	/**
	 * Bandwidth in bytes.
	 *
	 * @var integer Bandwidth in bytes
	 */
	protected int $bandwidthBytes = 0;

	/**
	 * Storage in bytes.
	 *
	 * @var integer Storage in bytes
	 */
	protected int $storageBytes = 0;

	/**
	 * Creation timestamp.
	 *
	 * @var DateTime|null Creation timestamp
	 */
	protected ?DateTime $created = null;

	/**
	 * Last update timestamp.
	 *
	 * @var DateTime|null Last update timestamp
	 */
	protected ?DateTime $updated = null;

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->addType(fieldName: 'organisationUuid', type: 'string');
		$this->addType(fieldName: 'period', type: 'datetime');
		$this->addType(fieldName: 'requestCount', type: 'integer');
		$this->addType(fieldName: 'bandwidthBytes', type: 'integer');
		$this->addType(fieldName: 'storageBytes', type: 'integer');
		$this->addType(fieldName: 'created', type: 'datetime');
		$this->addType(fieldName: 'updated', type: 'datetime');
	}//end __construct()

	/**
	 * JSON serialization
	 *
	 * @return array Serialized usage data
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return (new TypedFieldsJson())->pick(values: get_object_vars($this), names: self::JSON_FIELDS);
	}//end jsonSerialize()
}//end class

<?php

/**
 * OpenRegister Search Trail
 *
 * This file contains the class for handling search trail related operations
 * in the OpenRegister application.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db;

use DateTime;
use JsonSerializable;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailFieldTypes;
use OCP\AppFramework\Db\Entity;

/**
 * Entity class representing a Search Trail entry
 *
 * Manages search trail data and operations for tracking search queries
 * and their results for analytics and optimization purposes.
 *
 * @package OCA\OpenRegister\Db
 *
 * @SuppressWarnings(PHPMD.TooManyFields)
 *
 * @method string|null getUuid()
 * @method void setUuid(?string $uuid)
 * @method string|null getSearchTerm()
 * @method void setSearchTerm(?string $searchTerm)
 * @method void setQueryParameters(?array $queryParameters)
 * @method int|null getResultCount()
 * @method void setResultCount(?int $resultCount)
 * @method int|null getTotalResults()
 * @method void setTotalResults(?int $totalResults)
 * @method int|null getRegister()
 * @method void setRegister(?int $register)
 * @method int|null getSchema()
 * @method void setSchema(?int $schema)
 * @method string|null getRegisterUuid()
 * @method void setRegisterUuid(?string $registerUuid)
 * @method string|null getSchemaUuid()
 * @method void setSchemaUuid(?string $schemaUuid)
 * @method string|null getUser()
 * @method void setUser(?string $user)
 * @method string|null getUserName()
 * @method void setUserName(?string $userName)
 * @method string|null getRegisterName()
 * @method string|null getSchemaName()
 * @method string|null getSession()
 * @method void setSession(?string $session)
 * @method string|null getIpAddress()
 * @method void setIpAddress(?string $ipAddress)
 * @method string|null getUserAgent()
 * @method void setUserAgent(?string $userAgent)
 * @method string|null getRequestUri()
 * @method void setRequestUri(?string $requestUri)
 * @method string|null getHttpMethod()
 * @method void setHttpMethod(?string $httpMethod)
 * @method int|null getResponseTime()
 * @method void setResponseTime(?int $responseTime)
 * @method int|null getPage()
 * @method void setPage(?int $page)
 * @method DateTime|null getCreated()
 * @method void setCreated(?DateTime $created)
 * @method string|null getOrganisation()
 * @method void setOrganisation(?string $organisation)
 * @method bool|null getPublishedOnly()
 * @method void setPublishedOnly(?bool $publishedOnly)
 * @method int|null getLimit()
 * @method void setLimit(?int $limit)
 * @method int|null getOffset()
 * @method void setOffset(?int $offset)
 * @method bool|null getFacetsRequested()
 * @method void setFacetsRequested(?bool $facetsRequested)
 * @method bool|null getFacetableRequested()
 * @method void setFacetableRequested(?bool $facetableRequested)
 * @method void setFilters(?array $filters)
 * @method void setSortParameters(?array $sortParameters)
 * @method string|null getExecutionType()
 * @method void setExecutionType(?string $executionType)
 * @method int|null getSize()
 * @method void setSize(?int $size)
 *
 * @psalm-suppress PropertyNotSetInConstructor $id is set by Nextcloud's Entity base class
 */
class SearchTrail extends Entity implements JsonSerializable {
	use JsonFieldsTrait;
	use HydrateEmptyJsonAsNullTrait;

	/**
	 * Unique identifier for the search trail entry
	 *
	 * @var string|null Unique identifier for the search trail entry
	 */
	protected ?string $uuid = null;

	/**
	 * The search term used in the query
	 *
	 * @var string|null The search term used in the _search parameter
	 */
	protected ?string $searchTerm = null;

	/**
	 * The query parameters used in the search (excluding system parameters)
	 *
	 * @var array|null The query parameters used in the search, stored as JSON
	 */
	protected ?array $queryParameters = null;

	/**
	 * The number of results returned for this search
	 *
	 * @var integer|null The number of results returned for this search
	 */
	protected ?int $resultCount = null;

	/**
	 * The total number of matching results (before pagination)
	 *
	 * @var integer|null The total number of matching results
	 */
	protected ?int $totalResults = null;

	/**
	 * Register ID associated with the search
	 *
	 * @var integer|null Register ID associated with the search
	 */
	protected ?int $register = null;

	/**
	 * Schema ID associated with the search
	 *
	 * @var integer|null Schema ID associated with the search
	 */
	protected ?int $schema = null;

	/**
	 * UUID of the register associated with the search
	 *
	 * @var string|null UUID of the register associated with the search
	 */
	protected ?string $registerUuid = null;

	/**
	 * UUID of the schema associated with the search
	 *
	 * @var string|null UUID of the schema associated with the search
	 */
	protected ?string $schemaUuid = null;

	/**
	 * User ID associated with the search
	 *
	 * @var string|null User ID associated with the search
	 */
	protected ?string $user = null;

	/**
	 * Username associated with the search
	 *
	 * @var string|null Username associated with the search
	 */
	protected ?string $userName = null;

	/**
	 * Register name associated with the search
	 *
	 * @var string|null Register name associated with the search
	 */
	protected ?string $registerName = null;

	/**
	 * Schema name associated with the search
	 *
	 * @var string|null Schema name associated with the search
	 */
	protected ?string $schemaName = null;

	/**
	 * Session ID associated with the search
	 *
	 * @var string|null Session ID associated with the search
	 */
	protected ?string $session = null;

	/**
	 * IP address from which the search was performed
	 *
	 * @var string|null IP address from which the search was performed
	 */
	protected ?string $ipAddress = null;

	/**
	 * User agent string from the browser/client
	 *
	 * @var string|null User agent string from the browser/client
	 */
	protected ?string $userAgent = null;

	/**
	 * The request URI that was used for the search
	 *
	 * @var string|null The request URI that was used for the search
	 */
	protected ?string $requestUri = null;

	/**
	 * The HTTP method used for the search request
	 *
	 * @var string|null The HTTP method used for the search request
	 */
	protected ?string $httpMethod = null;

	/**
	 * Response time for the search in milliseconds
	 *
	 * @var integer|null Response time for the search in milliseconds
	 */
	protected ?int $responseTime = null;

	/**
	 * The page number requested (if pagination was used)
	 *
	 * @var integer|null The page number requested
	 */
	protected ?int $page = null;

	/**
	 * The limit parameter used for pagination
	 *
	 * @var integer|null The limit parameter used for pagination
	 */
	protected ?int $limit = null;

	/**
	 * The offset parameter used for pagination
	 *
	 * @var integer|null The offset parameter used for pagination
	 */
	protected ?int $offset = null;

	/**
	 * Whether facets were requested in the search
	 *
	 * @var boolean|null Whether facets were requested in the search
	 */
	protected ?bool $facetsRequested = null;

	/**
	 * Whether facetable field discovery was requested
	 *
	 * @var boolean|null Whether facetable field discovery was requested
	 */
	protected ?bool $facetableRequested = null;

	/**
	 * Search filters applied (excluding system parameters)
	 *
	 * @var array|null Search filters applied, stored as JSON
	 */
	protected ?array $filters = null;

	/**
	 * Sort parameters applied to the search
	 *
	 * @var array|null Sort parameters applied to the search, stored as JSON
	 */
	protected ?array $sortParameters = null;

	/**
	 * Whether the search was limited to published objects (historical)
	 *
	 * Read-only history. Object-level `published` metadata was retired
	 * (openspec deprecate-published-metadata), so nothing writes this any
	 * more and new rows take the column default. The `published_only` column
	 * itself was deliberately kept as historical tracking data, and the
	 * mapper selects `*`, so the entity MUST still declare it: without it
	 * `fromRow()` throws on every stored trail and the list endpoint 500s.
	 *
	 * @var boolean|null Whether the search was limited to published objects
	 */
	protected ?bool $publishedOnly = null;

	/**
	 * Search execution type (sync or async)
	 *
	 * @var string|null Search execution type (sync or async)
	 */
	protected ?string $executionType = null;

	/**
	 * Creation timestamp of the search trail entry
	 *
	 * @var DateTime|null Creation timestamp of the search trail entry
	 */
	protected ?DateTime $created = null;

	/**
	 * The unique identifier of the organization processing personal data
	 *
	 * @var string|null The unique identifier of the organization processing personal data
	 */
	protected ?string $organisationId = null;

	/**
	 * The type of organization identifier used
	 *
	 * @var string|null The type of organization identifier used
	 */
	protected ?string $organisationIdType = null;

	/**
	 * The expiration timestamp for this search trail entry
	 *
	 * @var DateTime|null The expiration timestamp for this search trail entry
	 */
	protected ?DateTime $expires = null;

	/**
	 * The size of the search trail entry in bytes
	 *
	 * @var integer|null The size of the search trail entry in bytes
	 */
	protected ?int $size = null;

	/**
	 * Constructor for the SearchTrail class
	 *
	 * Sets up field types for all properties
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
	 */
	public function __construct() {
		foreach (SearchTrailFieldTypes::types() as $fieldName => $type) {
			$this->addType(fieldName: $fieldName, type: $type);
		}
	}//end __construct()

	/**
	 * Get the query parameters
	 *
	 * @return array The query parameters or empty array if null
	 */
	public function getQueryParameters(): array {
		return ($this->queryParameters ?? []);
	}//end getQueryParameters()

	/**
	 * Get the filters
	 *
	 * @return array The filters or empty array if null
	 */
	public function getFilters(): array {
		return ($this->filters ?? []);
	}//end getFilters()

	/**
	 * Get the sort parameters
	 *
	 * @return array The sort parameters or empty array if null
	 */
	public function getSortParameters(): array {
		return ($this->sortParameters ?? []);
	}//end getSortParameters()

	/**
	 * Set the register name
	 *
	 * @param string|null $registerName The register name
	 *
	 * @return void
	 */
	public function setRegisterName(?string $registerName): void {
		$this->registerName = $registerName;
	}//end setRegisterName()

	/**
	 * Set the schema name
	 *
	 * @param string|null $schemaName The schema name
	 *
	 * @return void
	 */
	public function setSchemaName(?string $schemaName): void {
		$this->schemaName = $schemaName;
	}//end setSchemaName()

	/**
	 * Convert entity to JSON serializable array
	 *
	 * Prepares the entity data for JSON serialization
	 *
	 * @return (array|bool|int|null|string)[] Array of serializable entity data
	 *
	 * @psalm-return array{
	 *     id: int,
	 *     uuid: null|string,
	 *     searchTerm: null|string,
	 *     queryParameters: array|null,
	 *     resultCount: int|null,
	 *     totalResults: int|null,
	 *     register: int|null,
	 *     schema: int|null,
	 *     registerUuid: null|string,
	 *     schemaUuid: null|string,
	 *     user: null|string,
	 *     userName: null|string,
	 *     registerName: null|string,
	 *     schemaName: null|string,
	 *     session: null|string,
	 *     ipAddress: null|string,
	 *     userAgent: null|string,
	 *     requestUri: null|string,
	 *     httpMethod: null|string,
	 *     responseTime: int|null,
	 *     page: int|null,
	 *     limit: int|null,
	 *     offset: int|null,
	 *     facetsRequested: bool|null,
	 *     facetableRequested: bool|null,
	 *     filters: array|null,
	 *     sortParameters: array|null,
	 *     executionType: null|string,
	 *     created: null|string,
	 *     organisationId: null|string,
	 *     organisationIdType: null|string,
	 *     expires: null|string,
	 *     size: int|null
	 * }
	 */
	#[\Override]
	public function jsonSerialize(): array {
		// Every stored field except publishedOnly, in registration order.
		$names = array_diff(array_keys($this->getFieldTypes()), ['publishedOnly']);

		return (new TypedFieldsJson())->pick(values: get_object_vars($this), names: $names);
	}//end jsonSerialize()

	/**
	 * String representation of the search trail
	 *
	 * This magic method is required for proper entity handling in Nextcloud
	 * when the framework needs to convert the object to a string.
	 *
	 * @return string String representation of the search trail
	 */
	public function __toString(): string {
		// Return the UUID if available, otherwise return a descriptive string.
		if ($this->uuid !== null && $this->uuid !== '') {
			return $this->uuid;
		}

		return $this->fallbackLabel();
	}//end __toString()

	/**
	 * The label of a trail without a UUID: its search term, else its id, else a plain name.
	 *
	 * @return string The label.
	 */
	private function fallbackLabel(): string {
		if ($this->searchTerm !== null && $this->searchTerm !== '') {
			return 'Search: ' . $this->searchTerm;
		}

		if ($this->id !== null) {
			return 'SearchTrail #' . $this->id;
		}

		return 'Search Trail';
	}//end fallbackLabel()
}//end class

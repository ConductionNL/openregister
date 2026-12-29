<?php

/**
 * ODataService — the OData v4 read service over OpenRegister's registers.
 *
 * Answers the service document (every register/schema pair the caller may
 * read, one entity set each), the `$metadata` document (one open entity type
 * per entity set, its scalar properties typed from the schema) and an entity
 * set page. A page is read through `ObjectService::searchObjectsPaginated()`
 * with RBAC and multi-tenancy on, the same search the REST list runs, and
 * every row passes the property-level read rules and the explicit-reveal mask
 * before `$select` picks its columns. A schema that needs a declared purpose
 * (doelbinding) is listed only when the purpose is accepted and refused
 * exactly as the REST list refuses it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\OData
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\OData;

use DateTimeInterface;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\EncryptedFieldFilterException;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeRefusalReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use Throwable;

/**
 * Serves OData v4 documents and entity set pages.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */
class ODataService {
	/**
	 * The CSDL namespace of the entity types.
	 */
	public const NAMESPACE = 'OpenRegister';

	/**
	 * JSON Schema types (and string formats) and the EDM type each becomes.
	 *
	 * @var array<string, string>
	 */
	private const META_TYPES = [
		'created'      => 'Edm.DateTimeOffset',
		'updated'      => 'Edm.DateTimeOffset',
		'owner'        => 'Edm.String',
		'organisation' => 'Edm.String',
	];

	private const EDM_TYPES = [
		'string' => 'Edm.String',
		'date-time' => 'Edm.DateTimeOffset',
		'date' => 'Edm.Date',
		'integer' => 'Edm.Int64',
		'number' => 'Edm.Double',
		'boolean' => 'Edm.Boolean',
	];

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface   $registers Finds and lists registers, with the caller's rights.
	 * @param SchemaMapperInterface     $schemas   Finds schemas, with the caller's rights.
	 * @param ObjectOperationsInterface $objects   Runs the search.
	 * @param ODataReadRules            $rules     The schema and property read rules, the mask and the purpose guard.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly ObjectOperationsInterface $objects,
		private readonly ODataReadRules $rules,
	) {
	}//end __construct()

	/**
	 * The service document: one entity set per readable register/schema pair.
	 *
	 * @param string $serviceRoot The service root URL, ending in `/`.
	 *
	 * @return array{'@odata.context': string, value: list<array{name: string, kind: string, url: string}>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function serviceDocument(string $serviceRoot): array {
		$value = [];
		foreach ($this->readablePairs() as [$register, $schema]) {
			$value[] = [
				'name' => self::entitySetName(register: $register, schema: $schema),
				'kind' => 'EntitySet',
				'url' => self::ref(register: $register).'/'.self::schemaRef(schema: $schema),
			];
		}

		return ['@odata.context' => $serviceRoot.'$metadata', 'value' => $value];
	}//end serviceDocument()

	/**
	 * The CSDL `$metadata` document of the readable entity sets.
	 *
	 * Every entity type is open, keyed on `id`, and declares the schema's
	 * scalar properties; an object or array property is served as it is
	 * stored, as a dynamic property.
	 *
	 * @return string The CSDL XML.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function metadata(): string {
		$types = '';
		$sets = '';
		foreach ($this->readablePairs() as [$register, $schema]) {
			$name = self::entitySetName(register: $register, schema: $schema);
			$types .= self::entityType(name: $name, schema: $schema);
			$sets .= '<EntitySet Name="'.$name.'" EntityType="'.self::NAMESPACE.'.'.$name.'"/>';
		}

		return '<?xml version="1.0" encoding="utf-8"?>'
			.'<edmx:Edmx xmlns:edmx="http://docs.oasis-open.org/odata/ns/edmx" Version="4.0">'
			.'<edmx:DataServices><Schema xmlns="http://docs.oasis-open.org/odata/ns/edm" Namespace="'.self::NAMESPACE.'">'
			.$types
			.'<EntityContainer Name="Container">'.$sets.'</EntityContainer>'
			.'</Schema></edmx:DataServices></edmx:Edmx>';
	}//end metadata()

	/**
	 * One page of an entity set.
	 *
	 * @param array{root: string, register: string, schema: string} $address The entity set's address: the service
	 *                                                                       root URL (ending in `/`) and the register's
	 *                                                                       and schema's slug or id.
	 * @param array<string, mixed>                                  $params  The request parameters (`$filter`, `$top`, ...).
	 *
	 * @return array<string, mixed> The OData collection: `@odata.context`, `@odata.count`, `value`, and
	 *                              `@odata.nextLink` when the server cut the page.
	 *
	 * @throws ODataRefusal When the pair is not found or not readable, a purpose is refused, or an option is invalid.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function entitySet(array $address, array $params): array {
		[$register, $schema] = $this->readablePair(registerRef: $address['register'], schemaRef: $address['schema']);

		$translator = new ODataQueryTranslator(properties: self::propertyNames(schema: $schema));
		$options    = self::translatedOptions(translator: $translator, params: $params);
		$result     = $this->search(pair: [$register, $schema], requestParams: $options['params']);
		$rows       = $this->rows(view: [$schema, $translator, $options['select']], results: ($result['results'] ?? []));

		$context = $address['root'].'$metadata#'.self::entitySetName(register: $register, schema: $schema).self::selectSuffix(select: $options['select']);
		$total   = (int)($result['total'] ?? count($rows));
		$page    = ['@odata.context' => $context, '@odata.count' => $total, 'value' => $rows];
		$base    = $address['root'].self::ref(register: $register).'/'.self::schemaRef(schema: $schema);
		$next    = self::nextLink(options: ['total' => $total] + $options, params: $params);

		return self::withNextLink(page: $page, next: self::nextUrl(base: $base, query: $next));
	}//end entitySet()

	/**
	 * The page's rows: each search result row as an entity, narrowed to the selected names.
	 *
	 * @param array{0: Schema, 1: ODataQueryTranslator, 2: list<string>|null} $view    The schema, its translator and the selected names (null for all).
	 * @param iterable<mixed>                                                 $results The search result rows.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(array $view, iterable $results): array {
		[$schema, $translator, $select] = $view;

		$rows = [];
		foreach ($results as $item) {
			$rows[] = self::selected(entity: $this->entity(set: [$schema, $translator], item: $item), select: $select);
		}

		return $rows;
	}//end rows()

	/**
	 * The names of a schema's properties, as strings.
	 *
	 * @param Schema $schema The entity set's schema.
	 *
	 * @return list<string> The property names.
	 */
	private static function propertyNames(Schema $schema): array {
		return array_values(array_map('strval', array_keys(($schema->getProperties() ?? []))));
	}//end propertyNames()

	/**
	 * The next page's URL, or null when this page is the last.
	 *
	 * @param string      $base  The entity set's URL, without query.
	 * @param string|null $query The next page's query, or null when this page is the last.
	 *
	 * @return string|null
	 */
	private static function nextUrl(string $base, ?string $query): ?string {
		if ($query === null) {
			return null;
		}

		return $base.'?'.$query;
	}//end nextUrl()

	/**
	 * The page with its `@odata.nextLink` when the server cut it.
	 *
	 * @param array<string, mixed> $page The OData collection.
	 * @param string|null          $next The next page's URL, or null when this page is the last.
	 *
	 * @return array<string, mixed> The page, with the link when there is a next page.
	 */
	private static function withNextLink(array $page, ?string $next): array {
		if ($next !== null) {
			$page['@odata.nextLink'] = $next;
		}

		return $page;
	}//end withNextLink()

	/**
	 * The request's query options, translated; an invalid option or a `$select` of an unknown name is refused.
	 *
	 * @param ODataQueryTranslator $translator The translator of the entity set.
	 * @param array<string, mixed> $params     The request parameters.
	 *
	 * @return array{params: array<string, mixed>, select: list<string>|null, top: int|null, skip: int, limit: int}
	 *
	 * @throws ODataRefusal When an option is invalid or selects an unknown name.
	 */
	private static function translatedOptions(ODataQueryTranslator $translator, array $params): array {
		try {
			$options = $translator->translate(params: $params);
		} catch (InvalidArgumentException $e) {
			throw ODataRefusal::badRequest(message: $e->getMessage());
		}

		foreach (($options['select'] ?? []) as $name) {
			if ($translator->isSelectable(name: $name) === false) {
				throw ODataRefusal::badRequest(message: '$select: "'.$name.'" is not a property of this entity set');
			}
		}

		return $options;
	}//end translatedOptions()

	/**
	 * One page of the pair's objects, with RBAC and multitenancy applied.
	 *
	 * @param array{0: Register, 1: Schema} $pair          The register and schema.
	 * @param array<string, mixed>          $requestParams The translated search parameters.
	 *
	 * @return array<string, mixed> The paginated search result.
	 *
	 * @throws ODataRefusal When the filter addresses an encrypted field.
	 */
	private function search(array $pair, array $requestParams): array {
		[$register, $schema] = $pair;
		$this->objects->setRegister($register);
		$this->objects->setSchema($schema);
		$query = $this->objects->buildSearchQuery(
			requestParams: $requestParams,
			register: $register->getId(),
			schema: $schema->getId()
		);

		try {
			return $this->objects->searchObjectsPaginated(query: $query, _rbac: true, _multitenancy: true);
		} catch (EncryptedFieldFilterException $e) {
			throw ODataRefusal::badRequest(message: $e->getMessage());
		}
	}//end search()

	/**
	 * The `@odata.context` suffix of a `$select`: the selected names in parentheses, empty without one.
	 *
	 * @param list<string>|null $select The selected names, null for all.
	 *
	 * @return string
	 */
	private static function selectSuffix(?array $select): string {
		if ($select === null) {
			return '';
		}

		return '('.implode(',', $select).')';
	}//end selectSuffix()

	/**
	 * The query string of the next page, or null when the requested window is served.
	 *
	 * Without `$top` the server pages through everything; with a `$top` above
	 * the largest page, it pages through that many.
	 *
	 * @param array{top: int|null, skip: int, limit: int, total: int} $options The translated options and the matching row count.
	 * @param array<string, mixed>                                    $params  The request parameters.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public static function nextLink(array $options, array $params): ?string {
		$nextSkip = ($options['skip'] + $options['limit']);
		if ($nextSkip >= $options['total']) {
			return null;
		}

		$next = self::withRemainingTop(next: self::carriedOptions(params: $params), options: $options);
		if ($next === null) {
			return null;
		}

		$next['$skip'] = (string)$nextSkip;

		return self::queryString(options: $next);
	}//end nextLink()

	/**
	 * The next page's options with `$top` lowered by the page just served; null when the `$top` is used up.
	 *
	 * @param array<string, string>                       $next    The carried options.
	 * @param array{top: int|null, skip: int, limit: int} $options The translated options.
	 *
	 * @return array<string, string>|null
	 */
	private static function withRemainingTop(array $next, array $options): ?array {
		if ($options['top'] === null) {
			return $next;
		}

		$remaining = ($options['top'] - $options['limit']);
		if ($remaining <= 0) {
			return null;
		}

		$next['$top'] = (string)$remaining;
		return $next;
	}//end withRemainingTop()

	/**
	 * The non-empty options a next page repeats: `$filter`, `$select`, `$orderby` and `$count`.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, string>
	 */
	private static function carriedOptions(array $params): array {
		$carried = [];
		foreach (['$filter', '$select', '$orderby', '$count'] as $name) {
			if (isset($params[$name]) === true && (string)$params[$name] !== '') {
				$carried[$name] = (string)$params[$name];
			}
		}

		return $carried;
	}//end carriedOptions()

	/**
	 * Query options as a query string, the values percent-encoded and the `$` names as they are.
	 *
	 * @param array<string, string> $options The options in order.
	 *
	 * @return string
	 */
	private static function queryString(array $options): string {
		$parts = [];
		foreach ($options as $name => $value) {
			$parts[] = $name.'='.rawurlencode($value);
		}

		return implode('&', $parts);
	}//end queryString()

	/**
	 * The entity set name of a pair: register and schema slug, non-identifier characters as `_`.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public static function entitySetName(Register $register, Schema $schema): string {
		$name = preg_replace('/[^A-Za-z0-9_]/', '_', self::ref(register: $register).'_'.self::schemaRef(schema: $schema));
		if (preg_match('/^[A-Za-z_]/', (string)$name) !== 1) {
			$name = '_'.$name;
		}

		return (string)$name;
	}//end entitySetName()

	/**
	 * The CSDL entity type of a schema.
	 *
	 * @param string $name   The entity type name.
	 * @param Schema $schema The schema.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public static function entityType(string $name, Schema $schema): string {
		$xml = '<EntityType Name="'.$name.'" OpenType="true"><Key><PropertyRef Name="id"/></Key>'
			.'<Property Name="id" Type="Edm.String" Nullable="false"/>';
		foreach ($schema->getProperties() as $property => $definition) {
			$type = self::declarableType(property: $property, definition: $definition);
			if ($type !== null) {
				$xml .= '<Property Name="'.$property.'" Type="'.$type.'"/>';
			}
		}

		return $xml.self::metaProperties(schema: $schema).'</EntityType>';
	}//end entityType()

	/**
	 * The metadata columns an entity type declares: each unless a property of the same name already is or shadows it.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string The `Property` elements.
	 */
	private static function metaProperties(Schema $schema): string {
		$xml = '';
		foreach (self::META_TYPES as $meta => $type) {
			if (array_key_exists($meta, $schema->getProperties()) === false) {
				$xml .= '<Property Name="'.$meta.'" Type="'.$type.'"/>';
			}
		}

		return $xml;
	}//end metaProperties()

	/**
	 * The EDM type a property is declared with, or null when it is not declared: not scalar, not a
	 * valid OData identifier, or the key `id`.
	 *
	 * @param int|string $property   The property name.
	 * @param mixed      $definition The property definition.
	 *
	 * @return string|null
	 */
	private static function declarableType(int|string $property, mixed $definition): ?string {
		if (is_array($definition) === false || $property === 'id') {
			return null;
		}

		if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string)$property) !== 1) {
			return null;
		}

		return self::edmType(definition: $definition);
	}//end declarableType()

	/**
	 * The EDM type of a scalar property, or null for an object, array or untyped one.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 *
	 * @return string|null
	 */
	private static function edmType(array $definition): ?string {
		$type = ($definition['type'] ?? null);
		if (is_string($type) === false) {
			return null;
		}

		if ($type === 'string' && in_array(($definition['format'] ?? null), ['date-time', 'date'], true) === true) {
			return self::EDM_TYPES[$definition['format']];
		}

		return (self::EDM_TYPES[$type] ?? null);
	}//end edmType()

	/**
	 * One row as an OData entity, after the read rules; the caller applies `$select`.
	 *
	 * @param array{0: Schema, 1: ODataQueryTranslator} $set  The schema, and the translator that knows which names are metadata.
	 * @param mixed                                     $item The search result row.
	 *
	 * @return array<string, mixed>
	 */
	private function entity(array $set, mixed $item): array {
		[$schema, $translator] = $set;
		$readable = fn (array $probe): array => $this->rules->propertyRbac->filterReadableProperties($schema, $probe);
		[$data, $meta] = $this->recordAndMeta(item: $item, readable: $readable);

		$data = $this->rules->masks->masked(schema: $schema, object: $data);

		$entity = ['id' => (string)($meta['id'] ?? '')];
		foreach ($data as $key => $value) {
			if ($key !== 'id') {
				$entity[(string)$key] = $value;
			}
		}

		return array_replace($entity, self::metadataOf(meta: $meta, translator: $translator));
	}//end entity()

	/**
	 * The metadata columns of a row that OData exposes, dates as ISO 8601; `id` is the entity key, not metadata.
	 *
	 * @param array<string, mixed> $meta       The row's metadata.
	 * @param ODataQueryTranslator $translator Knows which names are metadata.
	 *
	 * @return array<string, mixed>
	 */
	private static function metadataOf(array $meta, ODataQueryTranslator $translator): array {
		$columns = [];
		foreach ($meta as $key => $value) {
			if ($key === 'id' || $translator->isMetadata(name: $key) === false) {
				continue;
			}

			if ($value instanceof DateTimeInterface) {
				$value = $value->format(DateTimeInterface::ATOM);
			}

			$columns[$key] = $value;
		}

		return $columns;
	}//end metadataOf()

	/**
	 * The entity with only its id and the `$select`ed names it has; the whole entity without a `$select`.
	 *
	 * @param array<string, mixed> $entity The entity.
	 * @param list<string>|null    $select The selected names, null for all.
	 *
	 * @return array<string, mixed>
	 */
	private static function selected(array $entity, ?array $select): array {
		if ($select === null) {
			return $entity;
		}

		$picked = ['id' => $entity['id']];
		foreach ($select as $name) {
			if (array_key_exists($name, $entity) === true) {
				$picked[$name] = $entity[$name];
			}
		}

		return $picked;
	}//end selected()

	/**
	 * The readable record and the metadata of one search result row.
	 *
	 * @param mixed    $item     An ObjectEntity, or a row array with an `@self` block.
	 * @param callable $readable Filters a record to the properties the caller may read.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The record and its metadata.
	 */
	private function recordAndMeta(mixed $item, callable $readable): array {
		if ($item instanceof ObjectEntity === true) {
			return $this->entityRecordAndMeta(item: $item, readable: $readable);
		}

		return $this->rowRecordAndMeta(item: $item, readable: $readable);
	}//end recordAndMeta()

	/**
	 * The readable record and the metadata of an object entity.
	 *
	 * @param ObjectEntity $item     The object.
	 * @param callable     $readable Keeps only the properties the caller may read.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The record and its metadata.
	 */
	private function entityRecordAndMeta(ObjectEntity $item, callable $readable): array {
		$data = $item->filterAsRecord(data: $item->getObject(), filter: $readable);
		$meta = [
			'id' => $item->getUuid(),
			'created' => $item->getCreated(),
			'updated' => $item->getUpdated(),
			'owner' => $item->getOwner(),
			'organisation' => $item->getOrganisation(),
		];
		return [$data, $meta];
	}//end entityRecordAndMeta()

	/**
	 * The readable record and the metadata of a row array, read from its `@self` block.
	 *
	 * @param mixed    $item     The row; anything but an array reads as an empty row.
	 * @param callable $readable Keeps only the properties the caller may read.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The record and its metadata.
	 */
	private function rowRecordAndMeta(mixed $item, callable $readable): array {
		$row = [];
		if (is_array($item) === true) {
			$row = $item;
		}

		$data = $readable($row);
		unset($data['@self']);
		return [$data, $this->rowMeta(row: $row)];
	}//end rowRecordAndMeta()

	/**
	 * The metadata of a row, read from its `@self` block: its id, created, updated, owner and organisation.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<string, mixed> The metadata.
	 */
	private function rowMeta(array $row): array {
		$self = $this->selfBlock(row: $row);
		return [
			'id' => ($self['id'] ?? $self['uuid'] ?? $row['id'] ?? null),
			'created' => ($self['created'] ?? null),
			'updated' => ($self['updated'] ?? null),
			'owner' => ($self['owner'] ?? null),
			'organisation' => ($self['organisation'] ?? null),
		];
	}//end rowMeta()

	/**
	 * The row's `@self` block, or an empty array when it has none.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<string, mixed> The metadata block.
	 */
	private function selfBlock(array $row): array {
		if (is_array(($row['@self'] ?? null)) === true) {
			return $row['@self'];
		}

		return [];
	}//end selfBlock()

	/**
	 * Resolve a pair the caller may read.
	 *
	 * @param string $registerRef The register's slug or id.
	 * @param string $schemaRef   The schema's slug or id.
	 *
	 * @return array{0: Register, 1: Schema}
	 *
	 * @throws ODataRefusal 404 when either is unknown or not readable; the purpose guard's own refusal.
	 */
	private function readablePair(string $registerRef, string $schemaRef): array {
		[$register, $schema] = $this->knownPair(registerRef: $registerRef, schemaRef: $schemaRef);
		if (in_array($schema->getId(), array_map('intval', $register->getSchemas()), true) === false
			|| $this->mayRead(schema: $schema) === false
		) {
			throw ODataRefusal::notFound();
		}

		$this->enforcePurpose(register: $register, schema: $schema);

		return [$register, $schema];
	}//end readablePair()

	/**
	 * Look up a register and a schema in it; either one missing is a 404.
	 *
	 * @param string $registerRef The register's slug or id.
	 * @param string $schemaRef   The schema's slug or id.
	 *
	 * @return array{0: Register, 1: Schema}
	 *
	 * @throws ODataRefusal 404 when either is unknown.
	 */
	private function knownPair(string $registerRef, string $schemaRef): array {
		try {
			$register = $this->registers->find($registerRef);
			$schema = (new SchemaRefInRegister(schemas: $this->schemas, registers: $this->registers))
				->find(schemaRef: $schemaRef, register: $register);
		} catch (Throwable $e) {
			throw ODataRefusal::notFound();
		}

		return [$register, $schema];
	}//end knownPair()

	/**
	 * Refuse a pair whose read purpose the purpose guard refuses; without a guard every pair passes.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return void
	 *
	 * @throws ODataRefusal The purpose guard's own refusal.
	 */
	private function enforcePurpose(Register $register, Schema $schema): void {
		if ($this->rules->purposeGuard === null) {
			return;
		}

		try {
			$this->rules->purposeGuard->enforce(register: $register, schema: $schema);
		} catch (ReadPurposeRefusalReaderInterface $refusal) {
			throw ODataRefusal::purpose(refusal: $refusal);
		}
	}//end enforcePurpose()

	/**
	 * Every register/schema pair the caller may read and needs no refused purpose for.
	 *
	 * The schemas are preloaded in one query (with the caller's organisation filter, as find()
	 * reads them), so each find() below is answered from the request's find cache.
	 *
	 * @return list<array{0: Register, 1: Schema}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 */
	private function readablePairs(): array {
		$pairs     = [];
		$registers = $this->registers->findAll();
		$this->schemas->preloadFiltered(ids: self::schemaIdsOf(registers: $registers));
		foreach ($registers as $register) {
			foreach (($register->getSchemas() ?? []) as $schemaId) {
				$schema = $this->readableSchema(register: $register, schemaId: $schemaId);
				if ($schema !== null) {
					$pairs[] = [$register, $schema];
				}
			}
		}

		return $pairs;
	}//end readablePairs()

	/**
	 * A register's listed schema, when it loads, the caller may read it and no purpose refuses it.
	 *
	 * @param Register $register The register that lists the schema.
	 * @param mixed    $schemaId The listed schema id.
	 *
	 * @return Schema|null The schema, or null when it is skipped.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 */
	private function readableSchema(Register $register, mixed $schemaId): Schema|null {
		try {
			$schema = $this->schemas->find((int)$schemaId);
		} catch (Throwable $e) {
			return null;
		}

		if ($this->mayRead(schema: $schema) === false) {
			return null;
		}

		if ($this->rules->purposeGuard !== null && $this->rules->purposeGuard->allows(register: $register, schema: $schema) === false) {
			return null;
		}

		return $schema;
	}//end readableSchema()

	/**
	 * The schema ids the registers name, each once.
	 *
	 * @param array<int, Register> $registers The registers.
	 *
	 * @return array<int, int> The ids.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 */
	private static function schemaIdsOf(array $registers): array {
		$ids = [];
		foreach ($registers as $register) {
			foreach (($register->getSchemas() ?? []) as $schemaId) {
				if (is_numeric($schemaId) === true) {
					$ids[(int)$schemaId] = (int)$schemaId;
				}
			}
		}

		return array_values($ids);
	}//end schemaIdsOf()

	/**
	 * Whether the caller may read the schema's objects.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool
	 */
	private function mayRead(Schema $schema): bool {
		try {
			$this->rules->permissions->checkPermission($schema, 'read');
		} catch (Throwable $e) {
			return false;
		}

		return true;
	}//end mayRead()

	/**
	 * A register's reference in a URL: its slug, else its id.
	 *
	 * @param Register $register The register.
	 *
	 * @return string
	 */
	private static function ref(Register $register): string {
		$slug = (string)($register->getSlug() ?? '');

		if ($slug === '') {
			return (string)$register->getId();
		}

		return $slug;
	}//end ref()

	/**
	 * A schema's reference in a URL: its slug, else its id.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string
	 */
	private static function schemaRef(Schema $schema): string {
		$slug = (string)($schema->getSlug() ?? '');

		if ($slug === '') {
			return (string)$schema->getId();
		}

		return $slug;
	}//end schemaRef()
}//end class

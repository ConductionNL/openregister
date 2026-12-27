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

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\EncryptedFieldFilterException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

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
	 * @param ObjectOperationsInterface $objects Runs the search.
	 * @param ODataReadablePairs        $pairs   The register/schema pairs the caller may read.
	 * @param ODataEntityShaper         $shaper  Turns a search result row into an OData entity.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly ODataReadablePairs $pairs,
		private readonly ODataEntityShaper $shaper,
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
		foreach ($this->pairs->readablePairs() as [$register, $schema]) {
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
		foreach ($this->pairs->readablePairs() as [$register, $schema]) {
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
	 * @param string               $registerRef The register's slug or id.
	 * @param string               $schemaRef   The schema's slug or id.
	 * @param array<string, mixed> $params      The request parameters (`$filter`, `$top`, ...).
	 * @param string               $serviceRoot The service root URL, ending in `/`.
	 *
	 * @return array<string, mixed> The OData collection: `@odata.context`, `@odata.count`, `value`, and
	 *                              `@odata.nextLink` when the server cut the page.
	 *
	 * @throws ODataRefusal When the pair is not found or not readable, a purpose is refused, or an option is invalid.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function entitySet(string $registerRef, string $schemaRef, array $params, string $serviceRoot): array {
		[$register, $schema] = $this->pairs->readablePair(registerRef: $registerRef, schemaRef: $schemaRef);

		$properties = array_values(array_map('strval', array_keys(($schema->getProperties() ?? []))));
		$translator = new ODataQueryTranslator(properties: $properties);
		$options    = self::translatedOptions(translator: $translator, params: $params);
		$result     = $this->search(pair: [$register, $schema], requestParams: $options['params']);

		$rows = [];
		foreach (($result['results'] ?? []) as $item) {
			$rows[] = $this->shaper->entity(schema: $schema, item: $item, translator: $translator, select: $options['select']);
		}

		$context = $serviceRoot.'$metadata#'.self::entitySetName(register: $register, schema: $schema)
			.self::selectSuffix(select: $options['select']);
		$total   = (int)($result['total'] ?? count($rows));
		$page    = ['@odata.context' => $context, '@odata.count' => $total, 'value' => $rows];

		$next = self::nextLink(options: $options, total: $total, params: $params);
		if ($next !== null) {
			$page['@odata.nextLink'] = $serviceRoot.self::ref(register: $register).'/'.self::schemaRef(schema: $schema).'?'.$next;
		}

		return $page;
	}//end entitySet()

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
	 * @param array{top: int|null, skip: int, limit: int} $options The translated options.
	 * @param int                                         $total   The matching row count.
	 * @param array<string, mixed>                        $params  The request parameters.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public static function nextLink(array $options, int $total, array $params): ?string {
		$nextSkip = ($options['skip'] + $options['limit']);
		if ($nextSkip >= $total) {
			return null;
		}

		$next = self::carriedOptions(params: $params);
		if ($options['top'] !== null) {
			$remaining = ($options['top'] - $options['limit']);
			if ($remaining <= 0) {
				return null;
			}

			$next['$top'] = (string)$remaining;
		}

		$next['$skip'] = (string)$nextSkip;

		return self::queryString(options: $next);
	}//end nextLink()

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

		// A metadata column is declared unless a property of the same name already is or shadows it.
		foreach (self::META_TYPES as $meta => $type) {
			if (array_key_exists($meta, $schema->getProperties()) === false) {
				$xml .= '<Property Name="'.$meta.'" Type="'.$type.'"/>';
			}
		}

		return $xml.'</EntityType>';
	}//end entityType()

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

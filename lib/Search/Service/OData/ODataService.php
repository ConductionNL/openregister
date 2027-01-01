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

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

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
	 * Constructor.
	 *
	 * @param ODataReadablePairs $pairs The register/schema pairs the caller may read.
	 * @param ODataPageSearch    $pages Translates the query options and runs the page search.
	 * @param ODataEntityReads   $reads Applies the read rules and shapes the rows.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function __construct(
		private readonly ODataReadablePairs $pairs,
		private readonly ODataPageSearch $pages,
		private readonly ODataEntityReads $reads,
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
			$types .= $this->reads->entityType(name: $name, schema: $schema);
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
		[$register, $schema] = $this->pairs->readablePair(registerRef: $address['register'], schemaRef: $address['schema']);

		$translator = new ODataQueryTranslator(properties: self::propertyNames(schema: $schema));
		$options    = $this->pages->translatedOptions(translator: $translator, params: $params);
		$result     = $this->pages->search(pair: [$register, $schema], requestParams: $options['params']);
		$rows       = $this->rows(view: [$schema, $translator, $options['select']], results: ($result['results'] ?? []));

		$context = $address['root'].'$metadata#'.self::entitySetName(register: $register, schema: $schema).self::selectSuffix(select: $options['select']);
		$total   = (int)($result['total'] ?? count($rows));
		$page    = ['@odata.context' => $context, '@odata.count' => $total, 'value' => $rows];
		$base    = $address['root'].self::ref(register: $register).'/'.self::schemaRef(schema: $schema);
		$next    = self::nextLink(options: ['total' => $total] + $options, params: $params);

		return self::withNextLink(page: $page, link: [$base, $next]);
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
			$rows[] = $this->entity(schema: $schema, item: $item, translator: $translator, select: $select);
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
	 * The page with its `@odata.nextLink` when the server cut it.
	 *
	 * @param array<string, mixed>       $page The OData collection.
	 * @param array{0: string, 1: ?string} $link The entity set's URL without query, and the next page's query (null when this page is the last).
	 *
	 * @return array<string, mixed> The page, with the link when there is a next page.
	 */
	private static function withNextLink(array $page, array $link): array {
		[$base, $next] = $link;
		if ($next !== null) {
			$page['@odata.nextLink'] = $base.'?'.$next;
		}

		return $page;
	}//end withNextLink()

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
		$nextSkip  = ($options['skip'] + $options['limit']);
		$remaining = self::remainingTop(options: $options);
		if ($nextSkip >= $options['total'] || $remaining === 0) {
			return null;
		}

		$next = self::carriedOptions(params: $params);
		if ($remaining !== null) {
			$next['$top'] = (string)$remaining;
		}

		$next['$skip'] = (string)$nextSkip;

		return self::queryString(options: $next);
	}//end nextLink()

	/**
	 * The rows a `$top` still asks for after this page: 0 when its window is served, null without `$top`.
	 *
	 * @param array{top: int|null, skip: int, limit: int, total: int} $options The translated options and the matching row count.
	 *
	 * @return int|null
	 */
	private static function remainingTop(array $options): ?int {
		if ($options['top'] === null) {
			return null;
		}

		return max(0, ($options['top'] - $options['limit']));
	}//end remainingTop()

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
	 * One row as an OData entity, after the read rules, with `$select` applied.
	 *
	 * @param Schema                    $schema     The schema.
	 * @param mixed                     $item       The search result row.
	 * @param ODataQueryTranslator      $translator Knows which names are metadata.
	 * @param list<string>|null         $select     The selected names, null for all.
	 *
	 * @return array<string, mixed>
	 */
	private function entity(Schema $schema, mixed $item, ODataQueryTranslator $translator, ?array $select): array {
		[$data, $meta] = $this->reads->record(schema: $schema, item: $item);

		$entity = ['id' => (string)($meta['id'] ?? '')];
		foreach ($data as $key => $value) {
			if ($key !== 'id') {
				$entity[(string)$key] = $value;
			}
		}

		$entity = array_replace($entity, $this->reads->metadataOf(meta: $meta, translator: $translator));

		return $this->reads->selected(entity: $entity, select: $select);
	}//end entity()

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

<?php

/**
 * OpenConnectorHttpProvider — serves a sourced schema's objects from a named
 * OpenConnector source, through the integration router, with a declared
 * response mapping.
 *
 * A schema declares `x-openregister-object-source` with
 * `provider: "openconnector-http"` and a config such as
 * `{"source": "bag", "find": "/adressen/{key}", "findAll": "/adressen",
 *   "results": "_embedded.adressen", "query": ["postcode"],
 *   "mapping": "bag-adres-to-object", "id": "identificatie"}`.
 * BAG, BRK and WOZ differ in URL and shape, not in mechanism, so a fourth
 * register is a schema file, not code. Read-only; a record is never stored.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProviderInterface;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouterInterface;
use OCA\OpenRegister\Service\Integration\UpstreamRequest;
use OCA\OpenRegister\Service\MappingService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Read-only object-source provider over a configured OpenConnector source.
 *
 * Every failure (no source configured, OpenConnector absent, the source
 * unreachable or refusing, a mapping that cannot be read) degrades to "no
 * record" here and is logged; the leaf's degrade contract
 * ({@see \OCA\OpenRegister\Service\Integration\ExternalRegisterDegrade}) is
 * what tells those apart for a person.
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */
class OpenConnectorHttpProvider implements ObjectSourceProviderInterface {
	use CountsThroughFindAll;

	/**
	 * The provider id a schema's object-source block names.
	 *
	 * @var string
	 */
	public const ID = 'openconnector-http';

	/**
	 * Reads the declared query and the rows of a list read.
	 *
	 * @var SourceListShape
	 */
	private readonly SourceListShape $listShape;

	/**
	 * Constructor.
	 *
	 * @param ExternalIntegrationRouterInterface $router Calls the OpenConnector source.
	 * @param MappingMapperInterface    $mappingMapper  Loads the declared mapping.
	 * @param MappingService            $mappingService Runs the declared mapping.
	 * @param LoggerInterface           $logger         Logs degraded reads.
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	public function __construct(
		private readonly ExternalIntegrationRouterInterface $router,
		private readonly MappingMapperInterface $mappingMapper,
		private readonly MappingService $mappingService,
		private readonly LoggerInterface $logger,
	) {
		$this->listShape = new SourceListShape();
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The provider id.
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return self::ID;
	}//end getId()

	/**
	 * {@inheritDoc}
	 *
	 * Always available: a schema without a configured source degrades per read.
	 *
	 * @return bool Always true.
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	#[\Override]
	public function isEnabled(): bool {
		return true;
	}//end isEnabled()

	/**
	 * {@inheritDoc}
	 *
	 * @param SourcedTable $source The register, the sourced schema and its object-source `config` block.
	 * @param string       $id     The key the source finds the record by.
	 *
	 * @return ObjectEntity|null The mapped record, or null when absent or unavailable.
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	#[\Override]
	public function find(SourcedTable $source, string $id): ?ObjectEntity {
		$config = $source->config;
		$record = $this->foundRecord(config: $config, key: $id);
		if ($record === null) {
			return null;
		}

		return $source->binding()->toEntity(uuid: $this->recordId(config: $config, found: ['record' => $record, 'fallback' => $id]), data: $record);
	}//end find()

	/**
	 * The mapped record the source finds by key; null when absent or unavailable.
	 *
	 * @param array<string, mixed> $config The object-source config.
	 * @param string               $key    The key the source finds the record by.
	 *
	 * @return array<string, mixed>|null
	 */
	private function foundRecord(array $config, string $key): ?array {
		$path = self::findPath(config: $config, key: $key);
		if ($path === null) {
			return null;
		}

		$body = $this->get(config: $config, request: new UpstreamRequest(method: 'GET', path: $path, options: ['query' => []]));
		if ($body === null || $body === []) {
			return null;
		}

		return $this->mapped(config: $config, raw: $body);
	}//end foundRecord()

	/**
	 * The declared `find` path with the key filled in; null without a key or a declared path.
	 *
	 * @param array<string, mixed> $config The object-source config.
	 * @param string               $key    The key, encoded into the path as given.
	 *
	 * @return string|null
	 */
	private static function findPath(array $config, string $key): ?string {
		$template = trim((string)($config['find'] ?? ''));
		if (trim($key) === '' || $template === '') {
			return null;
		}

		return str_replace('{key}', rawurlencode($key), $template);
	}//end findPath()

	/**
	 * The configured OpenConnector source id; empty when none is configured.
	 *
	 * @param array<string, mixed> $config The object-source config.
	 *
	 * @return string
	 */
	private static function sourceId(array $config): string {
		return trim((string)($config['source'] ?? ''));
	}//end sourceId()

	/**
	 * One read by key, told apart the way the leaf's degrade contract needs it.
	 *
	 * {@see find()} folds every failure into "no record", which is right for
	 * the object read path. A person looking at a case needs to know WHICH:
	 * a register that answered with nothing is a fact about the world, the
	 * other failures are about us. This answers the flags
	 * {@see \OCA\OpenRegister\Service\Integration\ExternalRegisterDegrade::evaluate()}
	 * reads: `key`, `appInstalled`, `configured`, `answered`, `refused`, `record`.
	 *
	 * A declared mapping that cannot run reads as not configured: the source
	 * answered, but in a shape the schema cannot show, which an administrator
	 * fixes. The raw record is never handed back in its place.
	 *
	 * @param array<string, mixed> $config The sourced schema's object-source `config` block.
	 * @param string               $key    The key the record is found by.
	 *
	 * @return array{key:string,appInstalled:bool,configured:bool,answered:bool,refused:bool,record:array<string,mixed>|null}
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	public function lookup(array $config, string $key): array {
		$key      = trim($key);
		$sourceId = self::sourceId(config: $config);
		$path     = self::findPath(config: $config, key: $key);
		if ($sourceId === '' || $path === null) {
			return self::flags(key: $key, changed: ['configured' => false, 'answered' => false]);
		}

		$body = $this->lookupCall(sourceId: $sourceId, path: $path);
		if ($body instanceof Throwable) {
			return self::lookupFailure(key: $key, error: $body);
		}

		return $this->answered(config: $config, answer: ['key' => $key, 'body' => $body]);
	}//end lookup()

	/**
	 * The lookup's GET at the configured source; the error, logged, when the call fails.
	 *
	 * @param string $sourceId The configured source.
	 * @param string $path     The path the record is found at.
	 *
	 * @return array<mixed>|Throwable The decoded answer, or why the call failed.
	 */
	private function lookupCall(string $sourceId, string $path): array|Throwable {
		try {
			return $this->router->call(
				provider: new ConfiguredSourceUpstream(sourceId: $sourceId),
				request: new UpstreamRequest(method: 'GET', path: $path, options: ['query' => []])
			);
		} catch (Throwable $e) {
			$this->logger->warning('[ObjectSource:openconnector-http] lookup failed: ' . $e->getMessage(), ['source' => $sourceId]);
			return $e;
		}
	}//end lookupCall()

	/**
	 * The lookup a failed call leaves: by its cause when the source was unavailable, else not answered.
	 *
	 * @param string    $key   The key the record is found by.
	 * @param Throwable $error Why the call failed.
	 *
	 * @return array{key:string,appInstalled:bool,configured:bool,answered:bool,refused:bool,record:array<string,mixed>|null}
	 */
	private static function lookupFailure(string $key, Throwable $error): array {
		if ($error instanceof ProviderUnavailableException) {
			return self::failed(key: $key, cause: $error->getCause());
		}

		return self::flags(key: $key, changed: ['answered' => false]);
	}//end lookupFailure()

	/**
	 * The lookup of a source that answered: no record, a mapped record, or a mapping that cannot run.
	 *
	 * @param array<string, mixed>                   $config The object-source config.
	 * @param array{key: string, body: array<mixed>} $answer The key, and the decoded answer.
	 *
	 * @return array{key:string,appInstalled:bool,configured:bool,answered:bool,refused:bool,record:array<string,mixed>|null}
	 */
	private function answered(array $config, array $answer): array {
		['key' => $key, 'body' => $body] = $answer;
		if ($body === []) {
			return self::flags(key: $key);
		}

		$record = $this->mapped(config: $config, raw: $body);
		if ($record === null) {
			return self::flags(key: $key, changed: ['configured' => false]);
		}

		return self::flags(key: $key, changed: ['record' => $record]);
	}//end answered()

	/**
	 * The lookup a router failure leaves, by its cause.
	 *
	 * @param string $key   The key.
	 * @param string $cause One of the ProviderUnavailableException causes.
	 *
	 * @return array{key:string,appInstalled:bool,configured:bool,answered:bool,refused:bool,record:array<string,mixed>|null}
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	public static function failed(string $key, string $cause): array {
		return match ($cause) {
			ProviderUnavailableException::CAUSE_OPENCONNECTOR_DOWN => self::flags(key: $key, changed: ['appInstalled' => false, 'answered' => false]),
			ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING => self::flags(key: $key, changed: ['configured' => false, 'answered' => false]),
			// The register answered and said no to us: not an outage.
			ProviderUnavailableException::CAUSE_PROVIDER_AUTH => self::flags(key: $key, changed: ['refused' => true]),
			default => self::flags(key: $key, changed: ['answered' => false]),
		};
	}//end failed()

	/**
	 * A lookup: by default a configured source that answered without a record.
	 *
	 * @param string               $key     The key.
	 * @param array<string, mixed> $changed The fields that differ from that default: `appInstalled`
	 *                                      (the connector app is there), `configured` (the source and
	 *                                      its mapping can be used), `answered` (the register answered),
	 *                                      `refused` (it answered no) and `record` (the mapped record).
	 *
	 * @return array{key:string,appInstalled:bool,configured:bool,answered:bool,refused:bool,record:array<string,mixed>|null}
	 */
	private static function flags(string $key, array $changed=[]): array {
		return array_merge(
			[
				'key' => $key,
				'appInstalled' => true,
				'configured' => true,
				'answered' => true,
				'refused' => false,
				'record' => null,
			],
			$changed
		);
	}//end flags()

	/**
	 * {@inheritDoc}
	 *
	 * Only the query parameters the config declares under `query` are passed on.
	 *
	 * @param SourcedTable         $source The register, the sourced schema and its object-source `config` block.
	 * @param array<string, mixed> $query  Query (filters/limit/offset).
	 *
	 * @return ObjectEntity[] The mapped records (possibly empty).
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	#[\Override]
	public function findAll(SourcedTable $source, array $query = []): array {
		$config = $source->config;
		$path   = trim((string)($config['findAll'] ?? ''));
		if ($path === '') {
			return [];
		}

		$body = $this->get(
			config: $config,
			request: new UpstreamRequest(method: 'GET', path: $path, options: ['query' => $this->listShape->declaredQuery(config: $config, query: $query)])
		);
		if (is_array($body) === false) {
			return [];
		}

		return $this->entities(source: $source, body: $body);
	}//end findAll()

	/**
	 * The mapped records of a list body as entities of the sourced schema; a row the mapping refuses is left out.
	 *
	 * @param SourcedTable $source The register, the sourced schema and its object-source `config` block.
	 * @param array<mixed> $body   The decoded list body.
	 *
	 * @return ObjectEntity[] The mapped records (possibly empty).
	 */
	private function entities(SourcedTable $source, array $body): array {
		$config   = $source->config;
		$entities = [];
		$binding  = $source->binding();
		foreach ($this->listShape->rows(body: $body, path: (string)($config['results'] ?? 'results')) as $index => $row) {
			$record = $this->mapped(config: $config, raw: $row);
			if ($record !== null) {
				$uuid       = $this->recordId(config: $config, found: ['record' => $record, 'fallback' => (string)$index]);
				$entities[] = $binding->toEntity(uuid: $uuid, data: $record);
			}
		}

		return $entities;
	}//end entities()

	/**
	 * The declared query parameters, taken from the query's filters.
	 *
	 * @param array<string, mixed> $config The object-source config.
	 * @param array<string, mixed> $query  The findAll() query.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	public static function declaredQuery(array $config, array $query): array {
		return (new SourceListShape())->declaredQuery(config: $config, query: $query);
	}//end declaredQuery()

	/**
	 * The rows of a list body at a dot path; a body that is itself a list is the rows.
	 *
	 * @param array<mixed> $body The decoded body.
	 * @param string       $path The dot path, e.g. `_embedded.adressen`.
	 *
	 * @return array<int|string, array<string, mixed>>
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	public static function rows(array $body, string $path): array {
		return (new SourceListShape())->rows(body: $body, path: $path);
	}//end rows()

	/**
	 * Send a GET at the configured source; null when the read fails.
	 *
	 * @param array<string, mixed> $config  The object-source config.
	 * @param UpstreamRequest      $request The GET, its path relative to the source.
	 *
	 * @return array<mixed>|null
	 */
	private function get(array $config, UpstreamRequest $request): ?array {
		$sourceId = self::sourceId(config: $config);
		if ($sourceId === '') {
			$this->logger->info('[ObjectSource:openconnector-http] no source configured for a sourced schema');
			return null;
		}

		return $this->fetch(sourceId: $sourceId, request: $request);
	}//end get()

	/**
	 * A request at the configured source; null, logged, when the read fails.
	 *
	 * @param string          $sourceId The configured source.
	 * @param UpstreamRequest $request  The request.
	 *
	 * @return array<mixed>|null
	 */
	private function fetch(string $sourceId, UpstreamRequest $request): ?array {
		try {
			return $this->router->call(provider: new ConfiguredSourceUpstream(sourceId: $sourceId), request: $request);
		} catch (Throwable $e) {
			$this->logger->warning('[ObjectSource:openconnector-http] read failed: ' . $e->getMessage(), ['source' => $sourceId]);
			return null;
		}
	}//end fetch()

	/**
	 * A raw record through the declared mapping; the raw record when none is declared.
	 *
	 * A declared mapping that cannot be loaded or run yields null, never the
	 * unmapped record, so a schema never shows fields in a shape it did not declare.
	 *
	 * @param array<string, mixed> $config The object-source config.
	 * @param array<mixed>         $raw    The raw record.
	 *
	 * @return array<string, mixed>|null
	 */
	private function mapped(array $config, array $raw): ?array {
		$reference = ($config['mapping'] ?? null);
		if ($reference === null || $reference === '') {
			return $raw;
		}

		try {
			$mapping = $this->mappingMapper->find(id: $reference);
			return $this->mappingService->executeMapping(mapping: $mapping, input: $raw);
		} catch (Throwable $e) {
			$this->logger->warning('[ObjectSource:openconnector-http] mapping failed: ' . $e->getMessage(), ['mapping' => $reference]);
			return null;
		}
	}//end mapped()

	/**
	 * The record's id: the declared `id` field of the mapped record, else the fallback.
	 *
	 * @param array<string, mixed>                                   $config The object-source config.
	 * @param array{record: array<string, mixed>, fallback: string} $found  The mapped record, and the key it was read by or its list position.
	 *
	 * @return string
	 */
	private function recordId(array $config, array $found): string {
		$field = (string)($config['id'] ?? 'id');
		$value = ($found['record'][$field] ?? null);
		if (is_scalar($value) === true && (string)$value !== '') {
			return (string)$value;
		}

		return $found['fallback'];
	}//end recordId()
}//end class

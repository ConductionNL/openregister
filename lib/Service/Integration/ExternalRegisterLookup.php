<?php

/**
 * ExternalRegisterLookup — the answer the external-register leaf renders:
 * one record of a sourced schema, read by key, with the reason when there
 * is none.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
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
 * @spec openspec/specs/object-source-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectSource\OpenConnectorHttpProvider;
use OCP\ICache;
use Throwable;

/**
 * Reads one external-register record for the leaf, through the schema's
 * object source, and says why when there is none.
 *
 * The record is read live and never copied into the host object. The
 * caller's read right on the sourced schema is asked first, every time, and a
 * refusal is the same null as a schema that does not exist, so the endpoint
 * cannot be used to learn which registers are configured. Only then is a
 * cached answer reused, for as long as
 * {@see ExternalRegisterDegrade::cacheSecondsFor()} allows.
 *
 * @spec openspec/specs/object-source-providers/spec.md
 */
class ExternalRegisterLookup implements ExternalRegisterLookupInterface {

	/**
	 * The object-source provider this leaf reads through.
	 *
	 * @var string
	 */
	private const PROVIDER = OpenConnectorHttpProvider::ID;

	/**
	 * Constructor.
	 *
	 * @param ExternalRegisterLookupAccess $access The register, the schema, the caller's read right and the log.
	 * @param ExternalRegisterLookupSource $source The source, the state of the read, the cache and the clock.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md
	 */
	public function __construct(
		private readonly ExternalRegisterLookupAccess $access,
		private readonly ExternalRegisterLookupSource $source,
	) {
	}//end __construct()

	/**
	 * The record of a sourced schema by key, or null when the caller may not
	 * read that schema or it does not exist.
	 *
	 * @param ExternalRecordRef $ref     The register, the sourced schema and the key.
	 * @param bool              $refresh Read the source again, ignoring a cached answer.
	 *
	 * @return array{state:string,adminActionable:bool,record:array<string,mixed>|null,fetchedAt:string,source:string|null,cacheSeconds:int}|null
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-an-external-register-record-renders-on-another-object
	 */
	#[\Override]
	public function read(ExternalRecordRef $ref, bool $refresh): array|null {
		$schemaEntity = $this->readableSchema(register: $ref->register, schema: $ref->schema);
		if ($schemaEntity === null) {
			return null;
		}

		$cacheKey = hash('sha256', $ref->register . "\n" . $ref->schema . "\n" . trim($ref->key));
		$cache    = $this->source->caches->createDistributed('openregister-external-register');
		$cached   = $this->cached(cache: $cache, cacheKey: $cacheKey, refresh: $refresh);
		if ($cached !== null) {
			return $cached;
		}

		return $this->freshAnswer(cache: $cache, cacheKey: $cacheKey, schema: $schemaEntity, key: $ref->key);
	}//end read()

	/**
	 * Read the source now and cache the answer for as long as its state allows.
	 *
	 * @param ICache $cache    The cache.
	 * @param string $cacheKey The answer's key.
	 * @param Schema $schema   The sourced schema.
	 * @param string $key      The key.
	 *
	 * @return array{state:string,adminActionable:bool,record:array<string,mixed>|null,fetchedAt:string,source:string|null,cacheSeconds:int}
	 */
	private function freshAnswer(ICache $cache, string $cacheKey, Schema $schema, string $key): array {
		$answer = $this->answer(schema: $schema, key: $key);
		if ($answer['cacheSeconds'] > 0) {
			$cache->set($cacheKey, $answer, $answer['cacheSeconds']);
		}

		return $answer;
	}//end freshAnswer()

	/**
	 * The schema, when it exists in the register and the caller may read it.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 *
	 * @return Schema|null The schema, or null either way it cannot be read.
	 */
	private function readableSchema(string $register, string $schema): ?Schema {
		try {
			$registerEntity = $this->access->registers->find(id: $register);
			$schemaEntity   = $this->access->schemas->find(id: $schema);
		} catch (Throwable $e) {
			$this->access->logger->info('[ExternalRegister] no such register or schema: ' . $e->getMessage());
			return null;
		}

		$allowed = $this->access->permissions->canReadSchema(schema: $schemaEntity, register: (string)$registerEntity->getId());
		if ($allowed !== true) {
			return null;
		}

		return $schemaEntity;
	}//end readableSchema()

	/**
	 * A cached answer, when there is one in the expected shape and no refresh was asked for.
	 *
	 * @param ICache $cache    The cache.
	 * @param string $cacheKey The answer's key.
	 * @param bool   $refresh  Read the source again, ignoring a cached answer.
	 *
	 * @return array<string,mixed>|null The answer, or null when none is held or a refresh was asked for.
	 */
	private function cached(ICache $cache, string $cacheKey, bool $refresh): ?array {
		if ($refresh === true) {
			return null;
		}

		$cached = $cache->get($cacheKey);
		if (is_array($cached) === false || isset($cached['state']) === false) {
			return null;
		}

		return $cached;
	}//end cached()

	/**
	 * Read the source and name the state.
	 *
	 * A schema that is not served by the HTTP object-source provider has no
	 * external register behind it: that is the source-absent state, explained,
	 * not an error.
	 *
	 * @param Schema $schema The sourced schema.
	 * @param string $key    The key.
	 *
	 * @return array{state:string,adminActionable:bool,record:array<string,mixed>|null,fetchedAt:string,source:string|null,cacheSeconds:int}
	 */
	private function answer(Schema $schema, string $key): array {
		$declaration = $schema->getObjectSource();
		$config      = [];
		$lookup      = ['key' => trim($key), 'appInstalled' => false];
		if ($declaration !== null && ($declaration['provider'] ?? null) === self::PROVIDER) {
			$config = (array)($declaration['config'] ?? []);
			$lookup = $this->source->http->lookup(config: $config, key: $key);
		}

		return $this->answerOf(evaluated: $this->source->degrade->evaluate(lookup: $lookup), config: $config);
	}//end answer()

	/**
	 * The answer for an evaluated lookup: its state, record, fetch time, source name and cache lifetime.
	 *
	 * @param array<string, mixed> $evaluated The degrade evaluation: `state`, `adminActionable` and `record`.
	 * @param array<string, mixed> $config    The HTTP provider config, empty when the schema has none.
	 *
	 * @return array{state:string,adminActionable:bool,record:array<string,mixed>|null,fetchedAt:string,source:string|null,cacheSeconds:int}
	 */
	private function answerOf(array $evaluated, array $config): array {
		$source = trim((string)($config['source'] ?? ''));
		if ($source === '') {
			$source = null;
		}

		return [
			'state' => $evaluated['state'],
			'adminActionable' => $evaluated['adminActionable'],
			'record' => $evaluated['record'],
			'fetchedAt' => gmdate('Y-m-d\TH:i:s\Z', $this->source->time->getTime()),
			'source' => $source,
			'cacheSeconds' => $this->source->degrade->cacheSecondsFor(state: $evaluated['state']),
		];
	}//end answerOf()
}//end class

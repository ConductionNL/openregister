<?php

/**
 * OpenRegister Schema Import — SchemaProvider value object.
 *
 * One configured source of schemas: a preset declared in code (DON, GGM,
 * schema.org) or a custom provider an administrator added. Carries the kind
 * (how to reach it), the dialect (how to read it), the kind-specific config,
 * the licence and the slug prefix. Never carries a credential: only whether
 * one is stored.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Provider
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

namespace OCA\OpenRegister\Service\SchemaImport\Provider;

use InvalidArgumentException;

/**
 * A schema provider record.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */
final class SchemaProvider {

	/**
	 * Every kind with the dialect that reads it.
	 *
	 * @var array<string, string>
	 */
	public const KIND_DIALECTS = [
		'json-schema-url' => 'json-schema',
		'json-schema-tree' => 'json-schema',
		'openapi-document' => 'openapi',
		'objecttypen-api' => 'objecttypen',
		'rdf-vocabulary' => 'rdf',
		'rdf-upload' => 'rdf',
		'ggm-release' => 'ggm',
	];

	/**
	 * The kinds an administrator may give a custom provider.
	 *
	 * @var array<int, string>
	 */
	public const CUSTOM_KINDS = ['json-schema-url', 'json-schema-tree', 'openapi-document', 'objecttypen-api', 'rdf-vocabulary'];

	/**
	 * Optional record keys and their defaults.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = ['slugPrefix' => '', 'allowedHosts' => [], 'hasSecret' => false, 'secretLabel' => ''];

	/**
	 * The provider id (lowercase letters, digits, dashes).
	 *
	 * @var string
	 */
	public readonly string $id;

	/**
	 * The preset id, or null for a custom provider.
	 *
	 * @var ?string
	 */
	public readonly ?string $preset;

	/**
	 * How the provider is reached.
	 *
	 * @var string
	 */
	public readonly string $kind;

	/**
	 * How its documents are read.
	 *
	 * @var string
	 */
	public readonly string $dialect;

	/**
	 * The display title.
	 *
	 * @var string
	 */
	public readonly string $title;

	/**
	 * Whether users can import from it.
	 *
	 * @var bool
	 */
	public readonly bool $enabled;

	/**
	 * Kind-specific configuration.
	 *
	 * @var array
	 */
	public readonly array $config;

	/**
	 * SPDX id, name, URL and attribution.
	 *
	 * @var array
	 */
	public readonly array $license;

	/**
	 * Prefix proposed for imported schema slugs.
	 *
	 * @var string
	 */
	public readonly string $slugPrefix;

	/**
	 * Extra hosts references may be fetched from.
	 *
	 * @var array
	 */
	public readonly array $allowedHosts;

	/**
	 * Whether a credential is stored.
	 *
	 * @var bool
	 */
	public readonly bool $hasSecret;

	/**
	 * What the credential is, for the admin form.
	 *
	 * @var string
	 */
	public readonly string $secretLabel;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record One key per field (design.md section 3.1); slugPrefix,
	 *                                     allowedHosts, hasSecret and secretLabel are optional.
	 */
	public function __construct(array $record) {
		$record = $record + self::DEFAULTS;
		$this->id = $record['id'];
		$this->preset = $record['preset'];
		$this->kind = $record['kind'];
		$this->dialect = $record['dialect'];
		$this->title = $record['title'];
		$this->enabled = $record['enabled'];
		$this->config = $record['config'];
		$this->license = $record['license'];
		$this->slugPrefix = $record['slugPrefix'];
		$this->allowedHosts = $record['allowedHosts'];
		$this->hasSecret = $record['hasSecret'];
		$this->secretLabel = $record['secretLabel'];
	}//end __construct()

	/**
	 * Build a custom provider from a request or stored record, validating it.
	 *
	 * @param array<string, mixed> $data The record.
	 *
	 * @return self The provider.
	 *
	 * @throws InvalidArgumentException When a field is missing or invalid; the message names the field.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public static function fromArray(array $data): self {
		return new self(record: [
			'id' => self::validId(id: trim((string)($data['id'] ?? ''))),
			'preset' => null,
			'kind' => ($kind = self::validKind(kind: (string)($data['kind'] ?? ''))),
			'dialect' => self::KIND_DIALECTS[$kind],
			'title' => self::validTitle(title: trim((string)($data['title'] ?? ''))),
			'enabled' => (bool)($data['enabled'] ?? true),
			'config' => self::validConfig(config: $data['config'] ?? []),
			'license' => self::stringMap(value: $data['license'] ?? []),
			'slugPrefix' => trim((string)($data['slugPrefix'] ?? '')),
			'allowedHosts' => self::hostList(hosts: (array)($data['allowedHosts'] ?? [])),
			'secretLabel' => trim((string)($data['secretLabel'] ?? '')),
		]);
	}//end fromArray()

	/**
	 * The record as the API and the store write it. Never a credential.
	 *
	 * @return array<string, mixed> The record.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function toArray(): array {
		return get_object_vars($this);
	}//end toArray()

	/**
	 * Whether this provider is a preset declared in code.
	 *
	 * @return bool True for a preset.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function isPreset(): bool {
		return $this->preset !== null;
	}//end isPreset()

	/**
	 * A copy with another enabled state and credential flag.
	 *
	 * @param bool $enabled Whether users can import from it.
	 * @param bool $hasSecret Whether a credential is stored.
	 *
	 * @return self The copy.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Value-object fields carried as data.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function withState(bool $enabled, bool $hasSecret): self {
		return new self(record: ['enabled' => $enabled, 'hasSecret' => $hasSecret] + get_object_vars($this));
	}//end withState()

	/**
	 * The id, when it has the allowed shape.
	 *
	 * @param string $id The trimmed id.
	 *
	 * @return string The id.
	 *
	 * @throws InvalidArgumentException When the id has another shape.
	 */
	private static function validId(string $id): string {
		if (preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/', $id) !== 1) {
			throw new InvalidArgumentException('id: use lowercase letters, digits and dashes');
		}

		return $id;
	}//end validId()

	/**
	 * The kind, when a custom provider may have it.
	 *
	 * @param string $kind The kind.
	 *
	 * @return string The kind.
	 *
	 * @throws InvalidArgumentException When the kind is not a custom kind.
	 */
	private static function validKind(string $kind): string {
		if (in_array($kind, self::CUSTOM_KINDS, true) === false) {
			throw new InvalidArgumentException('kind: a custom provider is one of ' . implode(', ', self::CUSTOM_KINDS));
		}

		return $kind;
	}//end validKind()

	/**
	 * The title, when it is not empty.
	 *
	 * @param string $title The trimmed title.
	 *
	 * @return string The title.
	 *
	 * @throws InvalidArgumentException When the title is empty.
	 */
	private static function validTitle(string $title): string {
		if ($title === '') {
			throw new InvalidArgumentException('title: a provider needs a title');
		}

		return $title;
	}//end validTitle()

	/**
	 * The config, when it is an object.
	 *
	 * @param mixed $config The raw config.
	 *
	 * @return array<string, mixed> The config.
	 *
	 * @throws InvalidArgumentException When the config is not an object.
	 */
	private static function validConfig(mixed $config): array {
		if (is_array($config) === false) {
			throw new InvalidArgumentException('config: must be an object');
		}

		return $config;
	}//end validConfig()

	/**
	 * The non-empty host names of a list.
	 *
	 * @param array<mixed> $hosts The raw list.
	 *
	 * @return array<int, string> The hosts.
	 */
	private static function hostList(array $hosts): array {
		return array_values(
			array_filter(
				array_map('strval', $hosts),
				static fn (string $host): bool => trim($host) !== ''
			)
		);
	}//end hostList()

	/**
	 * Keep only string values of a map.
	 *
	 * @param mixed $value The raw map.
	 *
	 * @return array<string, string> The string map.
	 */
	private static function stringMap(mixed $value): array {
		$out = [];
		if (is_array($value) === false) {
			return $out;
		}

		foreach ($value as $key => $item) {
			if (is_string($key) === true && is_scalar($item) === true) {
				$out[$key] = (string)$item;
			}
		}

		return $out;
	}//end stringMap()

}//end class

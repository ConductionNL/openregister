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
	 * Constructor.
	 *
	 * @param string $id The provider id (lowercase letters, digits, dashes).
	 * @param string|null $preset The preset id, or null for a custom provider.
	 * @param string $kind How the provider is reached.
	 * @param string $dialect How its documents are read.
	 * @param string $title The display title.
	 * @param bool $enabled Whether users can import from it.
	 * @param array<string, mixed> $config Kind-specific configuration.
	 * @param array<string, string> $license SPDX id, name, URL and attribution.
	 * @param string $slugPrefix Prefix proposed for imported schema slugs.
	 * @param array<int, string> $allowedHosts Extra hosts references may be fetched from.
	 * @param bool $hasSecret Whether a credential is stored.
	 * @param string $secretLabel What the credential is, for the admin form.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Value-object fields carried as data.
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) One field per record key of design.md section 3.1.
	 */
	public function __construct(
		public readonly string $id,
		public readonly ?string $preset,
		public readonly string $kind,
		public readonly string $dialect,
		public readonly string $title,
		public readonly bool $enabled,
		public readonly array $config,
		public readonly array $license,
		public readonly string $slugPrefix = '',
		public readonly array $allowedHosts = [],
		public readonly bool $hasSecret = false,
		public readonly string $secretLabel = '',
	) {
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
		$id = trim((string)($data['id'] ?? ''));
		if (preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/', $id) !== 1) {
			throw new InvalidArgumentException('id: use lowercase letters, digits and dashes');
		}

		$kind = (string)($data['kind'] ?? '');
		if (in_array($kind, self::CUSTOM_KINDS, true) === false) {
			throw new InvalidArgumentException('kind: a custom provider is one of ' . implode(', ', self::CUSTOM_KINDS));
		}

		$title = trim((string)($data['title'] ?? ''));
		if ($title === '') {
			throw new InvalidArgumentException('title: a provider needs a title');
		}

		$config = $data['config'] ?? [];
		if (is_array($config) === false) {
			throw new InvalidArgumentException('config: must be an object');
		}

		return new self(
			id: $id,
			preset: null,
			kind: $kind,
			dialect: self::KIND_DIALECTS[$kind],
			title: $title,
			enabled: (bool)($data['enabled'] ?? true),
			config: $config,
			license: self::stringMap(value: $data['license'] ?? []),
			slugPrefix: trim((string)($data['slugPrefix'] ?? '')),
			allowedHosts: array_values(
				array_filter(
					array_map('strval', (array)($data['allowedHosts'] ?? [])),
					static fn (string $host): bool => trim($host) !== ''
				)
			),
			hasSecret: false,
			secretLabel: trim((string)($data['secretLabel'] ?? ''))
		);
	}//end fromArray()

	/**
	 * The record as the API and the store write it. Never a credential.
	 *
	 * @return array<string, mixed> The record.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function toArray(): array {
		return [
			'id' => $this->id,
			'preset' => $this->preset,
			'kind' => $this->kind,
			'dialect' => $this->dialect,
			'title' => $this->title,
			'enabled' => $this->enabled,
			'config' => $this->config,
			'license' => $this->license,
			'slugPrefix' => $this->slugPrefix,
			'allowedHosts' => $this->allowedHosts,
			'hasSecret' => $this->hasSecret,
			'secretLabel' => $this->secretLabel,
		];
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
		return new self(
			id: $this->id,
			preset: $this->preset,
			kind: $this->kind,
			dialect: $this->dialect,
			title: $this->title,
			enabled: $enabled,
			config: $this->config,
			license: $this->license,
			slugPrefix: $this->slugPrefix,
			allowedHosts: $this->allowedHosts,
			hasSecret: $hasSecret,
			secretLabel: $this->secretLabel
		);
	}//end withState()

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

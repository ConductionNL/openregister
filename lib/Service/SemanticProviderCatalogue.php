<?php

/**
 * OpenRegister SemanticProviderCatalogue
 *
 * The list of installed schemas that provide a canonical semantic type, as the
 * integrations capability advertises it under `semanticProviders`. Building the
 * list reads every schema the caller can see and walks their `allOf` parents,
 * and Nextcloud builds the capabilities on every page load, so the list is
 * cached per user and dropped whenever a schema, a register or an app changes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\SemanticProvidersInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Lists `{ uri, register, registerSlug, schema, schemaSlug, appId, available, reason }`
 * for every semantic type an installed schema provides, cached per user.
 *
 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
 */
class SemanticProviderCatalogue implements SemanticProvidersInterface {

	/**
	 * The distributed cache namespace; {@see self::clear()} empties all of it.
	 */
	public const CACHE_PREFIX = 'openregister_semantic_providers';

	/**
	 * How long a cached list may live when no change event drops it first, in seconds.
	 */
	public const TTL = 3600;

	/**
	 * The reason a provider whose owning app is installed but disabled is unavailable.
	 */
	public const REASON_APP_DISABLED = 'app-disabled';

	/**
	 * The reason a provider whose owning app is not installed is unavailable.
	 */
	public const REASON_APP_NOT_INSTALLED = 'app-not-installed';

	/**
	 * Constructor.
	 *
	 * @param SchemaCatalogInterface $catalog      The register and schema mappers.
	 * @param SemanticTypeResolver   $resolver     Computes implemented types and owning apps.
	 * @param SemanticProviderViewer $viewer       The caller's cached list and the state of an app for them.
	 * @param LoggerInterface        $logger       Logs a failed enumeration.
	 *
	 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
	 */
	public function __construct(
		private readonly SchemaCatalogInterface $catalog,
		private readonly SemanticTypeResolver $resolver,
		private readonly SemanticProviderViewer $viewer,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The providers the current user can see, from the cache when it holds them.
	 *
	 * @return list<array<string, mixed>> One row per (semantic type, schema), ordered by uri then schema slug.
	 *
	 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
	 */
	#[\Override]
	public function list(): array {
		$cached = $this->viewer->cached();
		if ($cached !== null) {
			return $cached;
		}

		$rows = $this->build();
		$this->viewer->remember(rows: $rows);

		return $rows;
	}//end list()

	/**
	 * Drop every cached list, for all users.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
	 */
	public function clear(): void {
		$this->viewer->forget();
		$this->resolver->clearCache();
	}//end clear()

	/**
	 * Build the list from the schemas and registers the current user can see.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function build(): array {
		try {
			$schemas   = $this->catalog->schemas()->findAll();
			$registers = $this->catalog->registers()->findAll();
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[SemanticProviderCatalogue] enumeration failed, advertising no providers',
				context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $e->getMessage()]
			);
			return [];
		}

		return self::sorted(rows: $this->allRows(schemas: $schemas, registers: $registers));
	}//end build()

	/**
	 * The rows of every schema, in schema order.
	 *
	 * @param array<mixed> $schemas   Every schema the user can see.
	 * @param array<mixed> $registers Every register the user can see.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function allRows(array $schemas, array $registers): array {
		$rows = [];
		foreach ($schemas as $schema) {
			foreach ($this->rowsFor(schema: $schema, registers: $registers) as $row) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end allRows()

	/**
	 * The rows ordered by type uri, then by schema slug.
	 *
	 * @param list<array<string, mixed>> $rows The rows.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function sorted(array $rows): array {
		usort(
			$rows,
			static fn (array $a, array $b): int => [$a['uri'], (string) $a['schemaSlug']] <=> [$b['uri'], (string) $b['schemaSlug']]
		);

		return $rows;
	}//end sorted()

	/**
	 * One row per semantic type a schema provides.
	 *
	 * @param Schema         $schema    The schema.
	 * @param array<mixed>   $registers Every register the user can see.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rowsFor(Schema $schema, array $registers): array {
		$types = $this->resolver->implementedTypesOf(schema: $schema);
		if ($types === []) {
			return [];
		}

		$provider = $this->providerRow(schema: $schema, register: $this->registerOf(schema: $schema, registers: $registers));

		$rows = [];
		foreach ($types as $uri) {
			$rows[] = ['uri' => $uri] + $provider;
		}

		return $rows;
	}//end rowsFor()

	/**
	 * What every row of a schema shares: its register, the schema, the owning app and whether that app is available.
	 *
	 * @param Schema        $schema   The schema.
	 * @param Register|null $register The register the schema is in, if any.
	 *
	 * @return array<string, mixed> The row without its type uri.
	 */
	private function providerRow(Schema $schema, ?Register $register): array {
		$appId  = $this->resolver->owningAppOf(schema: $schema);
		$reason = $this->unavailableReason(appId: $appId);

		return [
			'register'     => $register?->getId(),
			'registerSlug' => $register?->getSlug(),
			'schema'       => $schema->getId(),
			'schemaSlug'   => $schema->getSlug(),
			'appId'        => $appId,
			'available'    => $reason === null,
			'reason'       => $reason,
		];
	}//end providerRow()

	/**
	 * The first register whose schema list holds the schema, or null.
	 *
	 * @param Schema       $schema    The schema.
	 * @param array<mixed> $registers Every register the user can see.
	 *
	 * @return Register|null
	 */
	private function registerOf(Schema $schema, array $registers): ?Register {
		$schemaId = (int) $schema->getId();
		foreach ($registers as $register) {
			if ($register instanceof Register === false) {
				continue;
			}

			$members = array_map('intval', (array) $register->getSchemas());
			if (in_array($schemaId, $members, true) === true) {
				return $register;
			}
		}

		return null;
	}//end registerOf()

	/**
	 * Why a provider owned by this app cannot be used, or null when it can.
	 *
	 * A schema with no owning app, or owned by OpenRegister itself, is always usable.
	 *
	 * @param string|null $appId The owning app id.
	 *
	 * @return string|null One of the REASON_* constants, or null.
	 */
	private function unavailableReason(string|null $appId): string|null {
		if ($appId === null || $appId === 'openregister') {
			return null;
		}

		try {
			return $this->appStateReason(appId: $appId);
		} catch (Throwable) {
			// Same fallback as the resolver: an app check that cannot run does not hide a provider.
			return null;
		}
	}//end unavailableReason()

	/**
	 * Why an app's provider is unavailable to the user: disabled, not installed, or null when it is enabled.
	 *
	 * @param string $appId The app id.
	 *
	 * @return string|null The reason.
	 *
	 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
	 */
	private function appStateReason(string $appId): string|null {
		if ($this->viewer->appEnabled(appId: $appId) === true) {
			return null;
		}

		if ($this->viewer->appInstalled(appId: $appId) === true) {
			return self::REASON_APP_DISABLED;
		}

		return self::REASON_APP_NOT_INSTALLED;
	}//end appStateReason()
}//end class

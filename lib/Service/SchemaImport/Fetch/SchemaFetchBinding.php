<?php

/**
 * OpenRegister Schema Import — binds the fetch transport and URL guard: the network, or fixtures when a test run asks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Fetch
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

namespace OCA\OpenRegister\Service\SchemaImport\Fetch;

use OCA\OpenRegister\Service\Security\SafeFetchUrl;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Wires SchemaFetchTransport and FetchUrlGuard.
 *
 * Without the environment variable OPENREGISTER_SCHEMA_IMPORT_FIXTURES the
 * HTTP transport and the plain SafeFetchUrl guard are bound, so a production
 * configuration never reaches the fixtures. With it set to a directory, the
 * fixture transport answers and the same guard checks every URL against the
 * manifest's name lookups.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
final class SchemaFetchBinding {

	/**
	 * The environment variable naming the fixture directory.
	 */
	public const FIXTURES_ENV = 'OPENREGISTER_SCHEMA_IMPORT_FIXTURES';

	/**
	 * Register the transport and the guard.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public static function register(IRegistrationContext $context): void {
		$context->registerService(
			SchemaFetchTransport::class,
			static fn (ContainerInterface $c): SchemaFetchTransport => self::transport(
				manifest: self::manifest(),
				http: static fn (): SchemaFetchTransport => $c->get(NextcloudSchemaFetchTransport::class)
			)
		);
		$context->registerService(
			FetchUrlGuard::class,
			static fn (): FetchUrlGuard => self::guard(manifest: self::manifest())
		);
	}//end register()

	/**
	 * The fixture manifest the environment names, or null outside a test run.
	 *
	 * @return FixtureManifest|null The manifest.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FixtureManifest::load is the manifest's named constructor.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public static function manifest(): ?FixtureManifest {
		$directory = getenv(self::FIXTURES_ENV);
		if ($directory === false || $directory === '') {
			return null;
		}

		return FixtureManifest::load(directory: $directory);
	}//end manifest()

	/**
	 * The transport: the fixtures when there is a manifest, else the HTTP transport.
	 *
	 * @param FixtureManifest|null                 $manifest The fixtures, or null.
	 * @param \Closure(): SchemaFetchTransport $http     Builds the HTTP transport.
	 *
	 * @return SchemaFetchTransport The transport.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public static function transport(?FixtureManifest $manifest, \Closure $http): SchemaFetchTransport {
		if ($manifest === null) {
			return $http();
		}

		return new FixtureFetchTransport(manifest: $manifest);
	}//end transport()

	/**
	 * The URL guard: SafeFetchUrl, with the manifest's lookups when there is one.
	 *
	 * @param FixtureManifest|null $manifest The fixtures, or null.
	 *
	 * @return FetchUrlGuard The guard.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SafeFetchUrl::assert is the app's one shared outbound URL guard.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public static function guard(?FixtureManifest $manifest): FetchUrlGuard {
		if ($manifest === null) {
			return new FetchUrlGuard();
		}

		$addresses = new FixtureAddressGuard(manifest: $manifest);
		return new FetchUrlGuard(check: static function (string $url) use ($addresses): void {
			SafeFetchUrl::assert(url: $url, addresses: $addresses);
		});
	}//end guard()

}//end class

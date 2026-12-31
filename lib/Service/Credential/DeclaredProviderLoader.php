<?php

/**
 * DeclaredProviderLoader — discovers app-declared credential providers.
 *
 * Walks the installed (enabled) apps and reads `lib/Settings/credential-providers.json`
 * from each app's OWN directory, read-only. Every entry is validated by
 * {@see DeclarationValidator}; a file that cannot be read, is not provider JSON, or
 * holds any entry that fails validation contributes NO admissible entry, so a broken
 * declaration denies rather than half-admits. OpenRegister's own file is the reviewed
 * catalogue and is never read as a declaration. Results are cached for the request.
 *
 * Nothing here admits a provider: it only reports what each app declared and whether
 * the declaration is well-formed. {@see DeclaredProviderResolver} decides admission.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-declarations-are-discovered-from-shipped-app-config-only
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCP\App\IAppManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Read-only discovery of the provider declarations installed apps ship.
 *
 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-declarations-are-discovered-from-shipped-app-config-only
 */
class DeclaredProviderLoader {

	/**
	 * App-relative path of a declaration file.
	 *
	 * @var string
	 */
	private const DECLARATION_PATH = '/lib/Settings/credential-providers.json';

	/**
	 * The app whose file at that path is the reviewed catalogue, not a declaration.
	 *
	 * @var string
	 */
	private const CATALOGUE_APP = 'openregister';

	/**
	 * Discovered declarations keyed by identifier, or null before the first walk.
	 *
	 * @var array<string, array{app: string, entry: array<string, mixed>, valid: bool, reason: string, lane: string}>|null
	 */
	private ?array $cache = null;

	/**
	 * Constructor.
	 *
	 * @param IAppManager          $appManager The installed apps and their paths.
	 * @param ProviderCatalogue    $catalogue  The reviewed catalogue an `extends` names.
	 * @param DeclarationValidator $validator  Validates each declared entry.
	 * @param LoggerInterface      $logger     Logs secret-free discovery warnings.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ProviderCatalogue $catalogue,
		private readonly DeclarationValidator $validator,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Every discovered declaration, valid or not, keyed by identifier.
	 *
	 * @return array<string, array{app: string, entry: array<string, mixed>, valid: bool, reason: string, lane: string}>
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-declarations-are-discovered-from-shipped-app-config-only
	 */
	public function all(): array {
		if ($this->cache !== null) {
			return $this->cache;
		}

		$this->cache = $this->discover();
		return $this->cache;
	}//end all()

	/**
	 * The declarations of every installed app except the catalogue, keyed by identifier.
	 *
	 * @return array<string, array{app: string, entry: array<string, mixed>, valid: bool, reason: string, lane: string}>
	 */
	private function discover(): array {
		$declarations = [];
		foreach ($this->installedAppIds() as $appId) {
			if ($appId === self::CATALOGUE_APP) {
				continue;
			}

			foreach ($this->loadApp(appId: $appId) as $identifier => $declaration) {
				$declarations[$identifier] = $declaration;
			}
		}

		return $declarations;
	}//end discover()

	/**
	 * One discovered declaration, or null when no enabled app declares the identifier.
	 *
	 * @param string $identifier The `<appId>:<localId>` identifier.
	 *
	 * @return array{app: string, entry: array<string, mixed>, valid: bool, reason: string, lane: string}|null
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-declared-providers-fail-closed-on-disable-uninstall-and-revocation
	 */
	public function get(string $identifier): ?array {
		return ($this->all()[$identifier] ?? null);
	}//end get()

	/**
	 * The declarations of one app; every entry is invalid when any one of them is.
	 *
	 * @param string $appId The app.
	 *
	 * @return array<string, array{app: string, entry: array<string, mixed>, valid: bool, reason: string, lane: string}>
	 */
	private function loadApp(string $appId): array {
		$providers = $this->readProviders(appId: $appId);
		if ($providers === null) {
			return [];
		}

		$outcomes     = $this->validateAll(appId: $appId, providers: $providers);
		$declarations = $this->declarationsOf(appId: $appId, providers: $providers, outcomes: $outcomes);
		$fileError    = $this->firstError(outcomes: $outcomes);
		if ($fileError === '') {
			return $declarations;
		}

		return $this->poisonedFor(appId: $appId, declarations: $declarations, fileError: $fileError);
	}//end loadApp()

	/**
	 * An app's own entries, tagged with the app and carrying their validation outcome.
	 *
	 * @param string               $appId     The app.
	 * @param array<mixed>         $providers The app's `providers` map.
	 * @param array<string, mixed> $outcomes  The validation outcome per identifier.
	 *
	 * @return array<string, array{app: string, entry: array<string, mixed>, valid: bool, reason: string, lane: string}>
	 */
	private function declarationsOf(string $appId, array $providers, array $outcomes): array {
		$entries = $this->ownEntries(appId: $appId, providers: $providers);
		return array_replace_recursive($this->tagged(appId: $appId, entries: $entries), array_intersect_key($outcomes, $entries));
	}//end declarationsOf()

	/**
	 * Log why an app's declaration admits nothing, and mark every entry of it invalid.
	 *
	 * @param string                              $appId        The app.
	 * @param array<string, array<string, mixed>> $declarations The app's declarations.
	 * @param string                              $fileError    The first error in the file.
	 *
	 * @return array<string, array{app: string, entry: array<string, mixed>, valid: bool, reason: string, lane: string}>
	 */
	private function poisonedFor(string $appId, array $declarations, string $fileError): array {
		$this->logger->warning('[DeclaredProviderLoader] declaration of app "' . $appId . '" admits nothing: ' . $fileError);
		return $this->poisoned(declarations: $declarations);
	}//end poisonedFor()

	/**
	 * Each entry of an app next to the app that declares it, keyed like the entries.
	 *
	 * @param string                                 $appId   The app.
	 * @param array<array-key, array<string, mixed>> $entries The app's own entries.
	 *
	 * @return array<array-key, array{app: string, entry: array<string, mixed>}>
	 */
	private function tagged(string $appId, array $entries): array {
		return array_map(static fn (array $entry): array => ['app' => $appId, 'entry' => $entry], $entries);
	}//end tagged()

	/**
	 * The validation outcome of every entry an app declares, keyed like the entries.
	 *
	 * @param string       $appId     The app.
	 * @param array<mixed> $providers The declared `providers` map.
	 *
	 * @return array<array-key, array{valid: bool, reason: string, lane: string}>
	 */
	private function validateAll(string $appId, array $providers): array {
		$outcomes = [];
		foreach ($providers as $key => $entry) {
			$outcomes[$key] = $this->validator->validate(
				appId: $appId,
				key: (string)$key,
				entry: $entry,
				catalogue: $this->catalogue->all()
			);
		}

		return $outcomes;
	}//end validateAll()

	/**
	 * The entries in the app's own `<appId>:` namespace that are objects.
	 *
	 * @param string       $appId     The app.
	 * @param array<mixed> $providers The declared `providers` map.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function ownEntries(string $appId, array $providers): array {
		$own = [];
		foreach ($providers as $key => $entry) {
			if (is_array($entry) === true && str_starts_with((string)$key, $appId . ':') === true) {
				$own[(string)$key] = $entry;
			}
		}

		return $own;
	}//end ownEntries()

	/**
	 * Why the first invalid entry fails, or an empty text when every entry is valid.
	 *
	 * @param array<array-key, array{valid: bool, reason: string, lane: string}> $outcomes The outcomes per entry.
	 *
	 * @return string
	 */
	private function firstError(array $outcomes): string {
		foreach ($outcomes as $key => $outcome) {
			if ($outcome['valid'] === false) {
				return 'entry "' . (string)$key . '": ' . $outcome['reason'];
			}
		}

		return '';
	}//end firstError()

	/**
	 * The declarations of a file with an invalid entry: none of them admits.
	 *
	 * @param array<string, array<string, mixed>> $declarations The file's declarations.
	 *
	 * @return array<string, array{app: string, entry: array<string, mixed>, valid: bool, reason: string, lane: string}>
	 */
	private function poisoned(array $declarations): array {
		foreach (array_keys($declarations) as $identifier) {
			$declarations[$identifier]['valid'] = false;
			$declarations[$identifier]['lane'] = '';
			if ($declarations[$identifier]['reason'] === '') {
				$declarations[$identifier]['reason'] = 'another entry of the same file is invalid';
			}
		}

		return $declarations;
	}//end poisoned()

	/**
	 * The `providers` map an app declares, or null when it declares nothing readable.
	 *
	 * @param string $appId The app.
	 *
	 * @return array<mixed>|null The map.
	 */
	private function readProviders(string $appId): ?array {
		$path = $this->declarationPath(appId: $appId);
		if ($path === null) {
			return null;
		}

		$providers = ($this->decodedFile(path: $path)['providers'] ?? null);
		if (is_array($providers) === false) {
			$this->logger->warning('[DeclaredProviderLoader] declaration of app "' . $appId . '" is not readable provider JSON');
			return null;
		}

		return $providers;
	}//end readProviders()

	/**
	 * The path of an app's declaration file, or null when the app has none or its path is unknown.
	 *
	 * @param string $appId The app.
	 *
	 * @return string|null The path.
	 */
	private function declarationPath(string $appId): ?string {
		try {
			$path = $this->appManager->getAppPath($appId) . self::DECLARATION_PATH;
		} catch (Throwable $e) {
			return null;
		}

		if (is_file($path) === false) {
			return null;
		}

		return $path;
	}//end declarationPath()

	/**
	 * A file's JSON object or array, or null when it cannot be read or decoded to one.
	 *
	 * @param string $path The file.
	 *
	 * @return array<mixed>|null
	 */
	private function decodedFile(string $path): ?array {
		if (is_readable($path) === false) {
			return null;
		}

		// A read that fails gives '', which decodes to null like any other unreadable file.
		$decoded = json_decode((string)file_get_contents($path), true);
		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end decodedFile()

	/**
	 * The installed app ids, or none when the app manager cannot list them.
	 *
	 * @return array<int, string> The app ids.
	 */
	private function installedAppIds(): array {
		try {
			return array_values(array_map('strval', $this->appManager->getInstalledApps()));
		} catch (Throwable $e) {
			$this->logger->warning('[DeclaredProviderLoader] installed apps could not be listed');
			return [];
		}
	}//end installedAppIds()
}//end class

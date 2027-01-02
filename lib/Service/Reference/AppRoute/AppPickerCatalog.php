<?php

/**
 * The enabled apps that ask for their own Smart Picker entry.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reference\AppRoute
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference\AppRoute;

use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Lists the enabled apps whose manifest declares `references.picker`, with their names and icons.
 *
 * The declarations come from the cached route index of each app, so a cold
 * cache reads each manifest once. The list itself is cached under the enabled
 * apps and their versions, so a warm request costs one cache read (the list is
 * read at `register()`, on every request), and kept for the rest of the request.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
 */
final class AppPickerCatalog {

	/**
	 * OpenRegister itself has the generic "Register objects" entry.
	 */
	private const OWN_APP = 'openregister';

	/**
	 * How long the list is kept; an enable, disable or upgrade changes its key at once.
	 */
	private const TTL = 3600;

	/**
	 * The declarations by app id, once read in this request.
	 *
	 * @var array<string, AppPickerDeclaration>|null
	 */
	private ?array $declarations = null;

	/**
	 * Constructor.
	 *
	 * @param AppRouteIndexes      $indexes      The cached route index per app.
	 * @param IAppManager          $appManager   The enabled apps, their names and icons.
	 * @param ICacheFactory|null   $cacheFactory Keeps the list between requests; null keeps it for this request only.
	 * @param LoggerInterface|null $logger       Receives the reason when the list cannot be read.
	 */
	public function __construct(
		private readonly AppRouteIndexes $indexes,
		private readonly IAppManager $appManager,
		private readonly ?ICacheFactory $cacheFactory=null,
		private readonly ?LoggerInterface $logger=null,
	) {
	}//end __construct()

	/**
	 * The catalog over a container's app manager, cache and logger, or null when it cannot give them.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return self|null
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public static function fromContainer(ContainerInterface $container): ?self {
		try {
			$apps   = $container->get(IAppManager::class);
			$caches = $container->get(ICacheFactory::class);
			$logger = $container->get(LoggerInterface::class);
		} catch (Throwable) {
			return null;
		}

		if (($apps instanceof IAppManager && $caches instanceof ICacheFactory && $logger instanceof LoggerInterface) === false) {
			return null;
		}

		$indexes = new AppRouteIndexes(appManager: $apps, cacheFactory: $caches, logger: $logger);
		return new self(indexes: $indexes, appManager: $apps, cacheFactory: $caches, logger: $logger);
	}//end fromContainer()

	/**
	 * The picker declaration of every enabled app that has one, by app id; none when they cannot be read.
	 *
	 * @return array<string, AppPickerDeclaration>
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public function declarations(): array {
		if ($this->declarations === null) {
			$this->declarations = $this->read();
		}

		return $this->declarations;
	}//end declarations()

	/**
	 * The declarations of the enabled apps, or none (with a warning) when they cannot be read.
	 *
	 * @return array<string, AppPickerDeclaration>
	 */
	private function read(): array {
		try {
			return $this->readFor(apps: array_map('strval', $this->appManager->getEnabledApps()));
		} catch (Throwable $exception) {
			$this->logger?->warning('[AppPickerCatalog] No app picker entries this request: '.$exception->getMessage(), ['exception' => $exception]);
			return [];
		}
	}//end read()

	/**
	 * The declarations of the given apps, from the cache when it holds them for these apps and versions.
	 *
	 * @param list<string> $apps The enabled apps.
	 *
	 * @return array<string, AppPickerDeclaration>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AppPickerDeclaration::fromArray() is the cached value object's named constructor.
	 */
	private function readFor(array $apps): array {
		$key    = $this->keyOf(apps: $apps);
		$cached = $this->cache()?->get($key);
		if (is_array($cached) === true) {
			return array_map(static fn (array $data): AppPickerDeclaration => AppPickerDeclaration::fromArray(data: $data), $cached);
		}

		$declarations = $this->collected(apps: $apps);
		$this->cache()?->set($key, array_map(static fn (AppPickerDeclaration $picker): array => $picker->toArray(), $declarations), self::TTL);
		return $declarations;
	}//end readFor()

	/**
	 * The declarations read from each app's route index.
	 *
	 * @param list<string> $apps The enabled apps.
	 *
	 * @return array<string, AppPickerDeclaration>
	 */
	private function collected(array $apps): array {
		$declarations = [];
		foreach ($apps as $appId) {
			$picker = $this->pickerOf(appId: $appId);
			if ($picker !== null) {
				$declarations[$appId] = $picker;
			}
		}

		return $declarations;
	}//end collected()

	/**
	 * The distributed cache of the list, or null without a cache factory.
	 *
	 * @return ICache|null
	 */
	private function cache(): ?ICache {
		return $this->cacheFactory?->createDistributed('openregister-app-pickers');
	}//end cache()

	/**
	 * The cache key of the list: the enabled apps and their versions.
	 *
	 * @param list<string> $apps The enabled apps.
	 *
	 * @return string
	 */
	private function keyOf(array $apps): string {
		$versions = [];
		foreach ($apps as $appId) {
			$versions[] = $appId.'@'.$this->appManager->getAppVersion($appId);
		}

		sort($versions);
		return 'pickers-'.md5(implode(',', $versions));
	}//end keyOf()

	/**
	 * The picker declaration of one app, or null when it asks for none.
	 *
	 * @param string $appId The app.
	 *
	 * @return AppPickerDeclaration|null
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public function declaration(string $appId): ?AppPickerDeclaration {
		return $this->declarations()[$appId] ?? null;
	}//end declaration()

	/**
	 * The app's icon, or an empty string when it has none.
	 *
	 * @param string $appId The app.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public function appIcon(string $appId): string {
		return (string)($this->appManager->getAppIcon($appId) ?? '');
	}//end appIcon()

	/**
	 * The declaration in one app's route index, skipping OpenRegister itself.
	 *
	 * @param string $appId The app.
	 *
	 * @return AppPickerDeclaration|null
	 */
	private function pickerOf(string $appId): ?AppPickerDeclaration {
		if ($appId === self::OWN_APP) {
			return null;
		}

		return $this->indexes->forApp(appId: $appId)?->picker;
	}//end pickerOf()

	/**
	 * The app's name from its info.xml, or its id when it has none.
	 *
	 * @param string $appId The app.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public function appName(string $appId): string {
		$name = trim((string)($this->appManager->getAppInfo($appId)['name'] ?? ''));
		if ($name === '') {
			return $appId;
		}

		return $name;
	}//end appName()
}//end class

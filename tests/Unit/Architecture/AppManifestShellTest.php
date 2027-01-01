<?php

declare(strict_types=1);

/**
 * The app shell is the manifest + registry + CnAppRoot shape
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * OpenRegister renders its whole shell from src/manifest.json through CnAppRoot
 * (REQ-OR-MAN-003/004/007/010/011): every page title and
 * menu label is a catalogue key, the build gate is part of check:specs, App.vue
 * is the CnAppRoot wrapper, the old router file is gone, and the registry hands
 * over kind-tagged pages instead of the deprecated customComponents prop.
 */
class AppManifestShellTest extends TestCase {

	/**
	 * Absolute path of a file in the repository.
	 *
	 * @param string $relative Path from the repository root.
	 *
	 * @return string
	 */
	private static function path(string $relative): string {
		return dirname(__DIR__, 3) . '/' . $relative;
	}//end path()

	/**
	 * The parsed src/manifest.json.
	 *
	 * @return array<string, mixed>
	 */
	private static function manifest(): array {
		$manifest = json_decode((string) file_get_contents(self::path('src/manifest.json')), true, 512, JSON_THROW_ON_ERROR);
		self::assertIsArray($manifest);
		return $manifest;
	}//end manifest()

	/**
	 * The keys of a frontend catalogue (l10n/<locale>.js).
	 *
	 * @param string $locale The locale.
	 *
	 * @return array<string, true>
	 */
	private static function catalogueKeys(string $locale): array {
		$source = (string) file_get_contents(self::path('l10n/' . $locale . '.js'));
		preg_match_all('/^\s*"((?:[^"\\\\]|\\\\.)*)"\s*:/m', $source, $matches);
		$keys = [];
		foreach ($matches[1] as $raw) {
			$keys[(string) json_decode('"' . $raw . '"')] = true;
		}

		return $keys;
	}//end catalogueKeys()

	/**
	 * Every menu entry, children included.
	 *
	 * @param array<int, array<string, mixed>> $items Menu entries.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function menuEntries(array $items): array {
		$all = [];
		foreach ($items as $item) {
			$all[] = $item;
			$all   = array_merge($all, self::menuEntries($item['children'] ?? []));
		}

		return $all;
	}//end menuEntries()

	/**
	 * The manifest names the action that closes the setup wizard on the server.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 *
	 * @return void
	 */
	public function testTheManifestNamesTheDismissSetupAction(): void {
		$this->assertSame('dismiss-setup', self::manifest()['setup']['dismissAction'] ?? null);
	}//end testTheManifestNamesTheDismissSetupAction()

	/**
	 * Every page title is a key of the frontend catalogue, so t() translates it.
	 *
	 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-titles-are-i18n-keys
	 *
	 * @return void
	 */
	public function testEveryPageTitleIsACatalogueKey(): void {
		$pages = self::manifest()['pages'];
		$this->assertNotEmpty($pages);

		foreach (['en', 'nl'] as $locale) {
			$keys    = self::catalogueKeys($locale);
			$missing = array_values(
				array_filter(
					array_column($pages, 'title'),
					static fn (string $title): bool => isset($keys[$title]) === false
				)
			);
			$this->assertSame([], $missing, 'page titles without a key in l10n/' . $locale . '.js');
		}
	}//end testEveryPageTitleIsACatalogueKey()

	/**
	 * Every menu label, nested entries included, is a key of the catalogue.
	 *
	 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-menu-labels-are-i18n-keys
	 *
	 * @return void
	 */
	public function testEveryMenuLabelIsACatalogueKey(): void {
		$entries = self::menuEntries(self::manifest()['menu']);
		$this->assertGreaterThan(count(self::manifest()['menu']), count($entries), 'the walk reaches the nested entries');

		foreach (['en', 'nl'] as $locale) {
			$keys    = self::catalogueKeys($locale);
			$missing = [];
			foreach ($entries as $entry) {
				if (isset($keys[$entry['label']]) === false) {
					$missing[] = $entry['label'];
				}
			}

			$this->assertSame([], $missing, 'menu labels without a key in l10n/' . $locale . '.js');
		}
	}//end testEveryMenuLabelIsACatalogueKey()

	/**
	 * check:specs runs check:manifest, which runs the manifest validator.
	 *
	 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-gate-is-wired-into-the-composite-check
	 *
	 * @return void
	 */
	public function testTheSpecsCompositeRunsTheManifestGate(): void {
		$scripts = json_decode((string) file_get_contents(self::path('package.json')), true, 512, JSON_THROW_ON_ERROR)['scripts'];

		$this->assertSame('node tests/validate-manifest.js', $scripts['check:manifest']);
		$this->assertContains('npm run check:manifest', array_map('trim', explode('&&', $scripts['check:specs'])));
		$this->assertFileExists(self::path('tests/validate-manifest.js'));
	}//end testTheSpecsCompositeRunsTheManifestGate()

	/**
	 * App.vue's template root is CnAppRoot with the #menu, #sidebar and #footer
	 * overrides, and nothing mounts NcContent or NcAppNavigation directly.
	 *
	 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-appvue-is-the-cnapproot-wrapper
	 *
	 * @return void
	 */
	public function testAppVueIsTheCnAppRootWrapper(): void {
		$source = (string) file_get_contents(self::path('src/App.vue'));
		$this->assertSame(1, preg_match('/<template>(.*)\n<\/template>/s', $source, $match));
		$template = (string) preg_replace('/<!--.*?-->/s', '', $match[1]);

		$this->assertSame(1, preg_match('/^\s*<([A-Za-z-]+)/', $template, $root));
		$this->assertSame('CnAppRoot', $root[1], 'the template root element');
		$this->assertMatchesRegularExpression('/<\/CnAppRoot>\s*$/', $template, 'CnAppRoot wraps the whole template');
		foreach (['menu', 'sidebar', 'footer'] as $slot) {
			$this->assertMatchesRegularExpression('/<template #' . $slot . '\b/', $template, '#' . $slot . ' override');
		}

		$this->assertDoesNotMatchRegularExpression('/<(NcContent|NcAppNavigation|nc-content|nc-app-navigation)\b/', $template);
	}//end testAppVueIsTheCnAppRootWrapper()

	/**
	 * There is no src/router/index.js, and main.js is the only module that
	 * builds a router.
	 *
	 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-legacy-router-file-is-gone
	 *
	 * @return void
	 */
	public function testTheLegacyRouterFileIsGone(): void {
		$this->assertFileDoesNotExist(self::path('src/router/index.js'));

		$builders = [];
		$files    = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::path('src'), RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			$name = $file->getPathname();
			if (preg_match('/\.(js|ts|vue)$/', $name) !== 1 || preg_match('/\.(spec|test)\.(js|ts)$/', $name) === 1) {
				continue;
			}

			$source = (string) file_get_contents($name);
			if (preg_match('/\bcreateRouter\s*\(|from\s+[\'"][.\/]+router(\/index)?(\.js)?[\'"]/', $source) === 1) {
				$builders[] = substr($name, strlen(self::path('')));
			}
		}

		$this->assertSame(['src/main.js'], $builders);
	}//end testTheLegacyRouterFileIsGone()

	/**
	 * Every entry of the default export in src/registry.js is built by the
	 * page() helper, and that helper returns a kind:"page" entry. The only
	 * other entries are the kind:"widget" components that fill a page's slot
	 * (the organisation pages' banner and usage panel, story #21665).
	 *
	 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-registry-uses-kindpage-wrapping
	 *
	 * @return void
	 */
	public function testEveryRegistryEntryIsAKindPageEntry(): void {
		$source = (string) file_get_contents(self::path('src/registry.js'));

		$this->assertSame(1, preg_match('/function page\(component\) \{(.*?)\n\}/s', $source, $helper));
		$this->assertSame(2, preg_match_all("/return \\{ kind: 'page', component/", $helper[1]), 'both branches of page() tag the entry');

		$this->assertSame(1, preg_match('/\nexport default \{\n(.*?)\n\}/s', $source, $body));
		$entries = (string) preg_replace(['#^\s*//.*$#m', '#/\*.*?\*/#s'], '', $body[1]);
		preg_match_all('/^\t([A-Za-z_$][\w$]*):\s*(\S+)/m', $entries, $matches, PREG_SET_ORDER);

		preg_match_all("/^\t([A-Za-z_$][\w$]*): \{\n\t\tkind: 'widget',\n(?:\t\t_note: .*\n)?\t\tcomponent: defineAsyncComponent\(/m", $entries, $widgets);
		$this->assertSame(['ActiveOrganisationBanner', 'OrganisationUsagePanel'], $widgets[1], 'the slot widgets are kind:"widget" entries');

		$this->assertGreaterThan(30, count($matches), 'every page component of the manifest is registered');
		foreach ($matches as $match) {
			if (in_array($match[1], $widgets[1], true) === true) {
				continue;
			}

			$this->assertStringStartsWith('page(', $match[2], $match[1] . ' is wrapped by page()');
		}
	}//end testEveryRegistryEntryIsAKindPageEntry()

	/**
	 * Neither App.vue nor main.js hands customComponents to CnAppRoot: App.vue
	 * binds registry, and main.js gives App manifest, registry and pageTypes.
	 *
	 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-no-customcomponents-prop
	 *
	 * @return void
	 */
	public function testNoCustomComponentsPropIsBound(): void {
		$app = (string) file_get_contents(self::path('src/App.vue'));
		$this->assertSame(1, preg_match('/<CnAppRoot\b([^>]*)>/s', $app, $tag));
		$this->assertStringContainsString(':registry="registry"', $tag[1]);
		$this->assertDoesNotMatchRegularExpression('/custom-?components/i', $tag[1]);

		$main = (string) file_get_contents(self::path('src/main.js'));
		$this->assertSame(1, preg_match('/h\(App, \{(.*?)\}\)/s', $main, $props));
		preg_match_all('/^\s*(\w+):/m', $props[1], $names);
		$this->assertSame(['manifest', 'registry', 'pageTypes'], $names[1]);
	}//end testNoCustomComponentsPropIsBound()

	/**
	 * The foundation app names no Conduction-app dependency: the key is absent
	 * or the empty list.
	 *
	 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-foundation-declares-no-dependencies
	 *
	 * @return void
	 */
	public function testTheFoundationDeclaresNoDependencies(): void {
		$manifest = self::manifest();

		if (array_key_exists('dependencies', $manifest) === true) {
			$this->assertSame([], $manifest['dependencies']);
			return;
		}

		$this->assertArrayNotHasKey('dependencies', $manifest);
	}//end testTheFoundationDeclaresNoDependencies()

	/**
	 * Every page id is unique, and every menu entry that names a route names a
	 * declared page, so no menu destination is missing from pages[].
	 *
	 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-page-count-matches-the-manifest-validator
	 *
	 * @return void
	 */
	public function testEveryPageIdIsUniqueAndEveryMenuRouteIsAPage(): void {
		$manifest = self::manifest();
		$ids      = array_map(static fn (array $page): string => (string) $page['id'], $manifest['pages']);

		$this->assertNotEmpty($ids);
		$this->assertSame(array_values(array_unique($ids)), $ids, 'Duplicate page id in src/manifest.json');

		foreach (self::menuEntries($manifest['menu']) as $entry) {
			if (isset($entry['route']) === false) {
				continue;
			}

			$this->assertContains($entry['route'], $ids, 'Menu entry ' . (string) $entry['id'] . ' routes to an undeclared page');
		}
	}//end testEveryPageIdIsUniqueAndEveryMenuRouteIsAPage()

	/**
	 * The top-level version is a semver string at 1.0.0 or above (Tier-4).
	 *
	 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-tier-4-ships-at-100-or-above
	 *
	 * @return void
	 */
	public function testTheVersionIsSemverAtOrAboveOnePointZero(): void {
		$version = self::manifest()['version'] ?? null;

		$this->assertIsString($version);
		$this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/', $version);
		$this->assertTrue(version_compare($version, '1.0.0', '>='), 'Manifest version ' . $version . ' is below 1.0.0');
	}//end testTheVersionIsSemverAtOrAboveOnePointZero()
}//end class

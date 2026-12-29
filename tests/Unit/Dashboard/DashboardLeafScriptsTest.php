<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The leaf bundles the dashboard tile loads when drawn: the enabled providing
 * apps with a built bundle, each contributing its translations for the user's
 * language first (.mjs before .js), then its leaves chunks, all with a version
 * suffix; an unresolvable app adds nothing.
 *
 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Dashboard;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Dashboard\DashboardLeafScripts;
use OCA\OpenRegister\Service\EntryScripts;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LeafClientBundlesInterface;
use OCA\OpenRegister\Service\ScriptManifestLoader;
use OCP\App\AppPathNotFoundException;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

class DashboardLeafScriptsTest extends TestCase
{
    private const FILES = ['planninq/l10n/nl.js', 'pipelinq/l10n/nl.js', 'pipelinq/l10n/nl.mjs'];

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/dashboard-leaf-scripts-'.getmypid().'-'.bin2hex(random_bytes(4));
        mkdir($this->root.'/planninq/l10n', 0777, true);
        mkdir($this->root.'/pipelinq/l10n', 0777, true);
        mkdir($this->root.'/humaniq', 0777, true);
        foreach (self::FILES as $file) {
            touch($this->root.'/'.$file);
        }
    }

    protected function tearDown(): void
    {
        foreach (self::FILES as $file) {
            unlink($this->root.'/'.$file);
        }

        foreach (['planninq/l10n', 'pipelinq/l10n', 'planninq', 'pipelinq', 'humaniq', ''] as $dir) {
            rmdir($this->root.'/'.$dir);
        }
    }

    /**
     * Scripts over a catalogue of these render-surface apps, all bundled and enabled.
     *
     * @param array<int, string|null> $renderApps One entry per render-surface leaf.
     * @param string[]                $bundled    Apps that ship js/<app>-leaves.js.
     * @param string[]                $enabled    Apps enabled for the user.
     */
    private function scripts(array $renderApps, array $bundled, array $enabled): DashboardLeafScripts
    {
        $leaves = $this->createMock(LeafClientBundlesInterface::class);
        $leaves->method('renderSurfaceApps')->willReturn($renderApps);
        $leaves->method('hasLeafBundle')->willReturnCallback(static fn (string $appId): bool => in_array($appId, $bundled, true));

        $apps = $this->createMock(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturnCallback(static fn (string $appId): bool => in_array($appId, $enabled, true));
        $apps->method('getAppWebPath')->willReturnCallback(static fn (string $appId): string => '/custom_apps/'.$appId);
        $apps->method('getAppVersion')->willReturnCallback(static fn (string $appId): string => $appId.'-1.0.0');
        $apps->method('getAppPath')->willReturnCallback(
            function (string $appId): string {
                if ($appId === 'gone') {
                    throw new AppPathNotFoundException($appId);
                }

                return $this->root.'/'.$appId;
            }
        );

        return new DashboardLeafScripts($leaves, $apps, new EntryScripts());
    }

    /**
     * @return string[] The leaves chunk URLs of an app.
     */
    private function chunks(string $appId): array
    {
        $suffix = '?v='.substr(md5($appId.'-1.0.0'), 0, 8);
        $chunks = (new ScriptManifestLoader())->resolveEntryScripts($appId, 'leaves') ?? [$appId.'-leaves'];
        return array_map(static fn (string $chunk): string => '/custom_apps/'.$appId.'/js/'.$chunk.'.js'.$suffix, $chunks);
    }

    /**
     * The Nextcloud dashboard ships no register descriptor, so the page-level
     * LeafScriptListener loads no leaf bundle there; the tile must, or
     * planninq's projects leaf never renders in the grid.
     */
    public function testTheGridGetsEachEnabledProvidingAppsLeafBundleOnce(): void
    {
        $scripts = $this->scripts(
            ['planninq', null, 'planninq', 'pipelinq', 'humaniq', 'openregister'],
            ['planninq', 'humaniq', 'openregister'],
            ['planninq', 'pipelinq', 'openregister']
        );

        // pipelinq ships no bundle, humaniq is disabled, built-ins (null) and
        // OpenRegister's own leaves ride on the userDashboard entry.
        self::assertSame(['planninq'], $scripts->apps());
    }

    public function testEachAppContributesItsTranslationsThenItsLeavesChunksInOrder(): void
    {
        $all     = ['planninq', 'pipelinq', 'humaniq'];
        $scripts = $this->scripts($all, $all, $all);

        $expected = array_merge(
            ['/custom_apps/planninq/l10n/nl.js?v='.substr(md5('planninq-1.0.0'), 0, 8)],
            $this->chunks('planninq'),
            // Nextcloud serves an app's .mjs catalogue before its .js one.
            ['/custom_apps/pipelinq/l10n/nl.mjs?v='.substr(md5('pipelinq-1.0.0'), 0, 8)],
            $this->chunks('pipelinq'),
            // No catalogue for the language: only the bundle.
            $this->chunks('humaniq')
        );

        self::assertSame($expected, $scripts->urls('nl'));
    }

    public function testAnAppWithoutACatalogueForTheLanguageLoadsOnlyItsBundle(): void
    {
        self::assertSame($this->chunks('planninq'), $this->scripts(['planninq'], ['planninq'], ['planninq'])->urls('de'));
    }

    public function testAnAppWhosePathCannotBeResolvedAddsNothing(): void
    {
        self::assertSame([], $this->scripts(['gone'], ['gone'], ['gone'])->urls('nl'));
        self::assertSame([], $this->scripts([], [], [])->urls('nl'));
    }
}

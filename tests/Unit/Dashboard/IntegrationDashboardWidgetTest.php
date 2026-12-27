<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The umbrella integrations tile on the Nextcloud dashboard: a stable id, a
 * translated title, OpenRegister's icon and a link to its own dashboard.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Dashboard;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Dashboard\IntegrationDashboardWidget;
use OCA\OpenRegister\Dashboard\DashboardLeafScripts;
use OCA\OpenRegister\Service\EntryScripts;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LeafClientBundlesInterface;
use OCP\App\IAppManager;
use OCP\AppFramework\Services\IInitialState;
use OCA\OpenRegister\Service\ScriptManifestLoader;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\IWidget;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Util;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class IntegrationDashboardWidgetTest extends TestCase
{
    private function widget(
        ?IURLGenerator $urls = null,
        ?LeafClientBundlesInterface $leaves = null,
        ?IAppManager $apps = null,
        ?IInitialState $state = null
    ): IntegrationDashboardWidget
    {

        $l10n = $this->createMock(IL10N::class);
        $l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:'.$text);
        $l10n->method('getLanguageCode')->willReturn('nl');

        return new IntegrationDashboardWidget(
            $l10n,
            $urls ?? $this->createMock(IURLGenerator::class),
            $state ?? $this->createMock(IInitialState::class),
            new DashboardLeafScripts($leaves ?? $this->leaves([], []), $apps ?? $this->appsEnabled([]), new EntryScripts())
        );
    }

    public function testItIsADashboardWidgetWithAnIcon(): void
    {
        $widget = $this->widget();

        self::assertInstanceOf(IWidget::class, $widget);
        self::assertInstanceOf(IIconWidget::class, $widget);
    }

    public function testItHasAStableIdOrderAndIconClass(): void
    {
        $widget = $this->widget();

        self::assertSame('openregister-integrations', $widget->getId());
        self::assertSame(50, $widget->getOrder());
        self::assertSame('icon-openregister', $widget->getIconClass());
    }

    public function testTheTitleIsTranslated(): void
    {
        self::assertSame('nl:OpenRegister integrations', $this->widget()->getTitle());
    }

    public function testTheIconIsOpenRegistersDarkLogoAsAnAbsoluteUrl(): void
    {
        $urls = $this->createMock(IURLGenerator::class);
        $urls->expects(self::once())->method('imagePath')
            ->with('openregister', 'app-dark.svg')
            ->willReturn('/apps/openregister/img/app-dark.svg');
        $urls->expects(self::once())->method('getAbsoluteURL')
            ->with('/apps/openregister/img/app-dark.svg')
            ->willReturn('https://nc/apps/openregister/img/app-dark.svg');

        self::assertSame('https://nc/apps/openregister/img/app-dark.svg', $this->widget($urls)->getIconUrl());
    }

    public function testTheTitleLinksToOpenRegistersDashboard(): void
    {
        $urls = $this->createMock(IURLGenerator::class);
        $urls->expects(self::once())->method('linkToRouteAbsolute')
            ->with('openregister.dashboard.page')
            ->willReturn('https://nc/apps/openregister/');

        self::assertSame('https://nc/apps/openregister/', $this->widget($urls)->getUrl());
    }

    public function testLoadingAddsTheUserDashboardEntryScripts(): void
    {
        $scripts = new ReflectionProperty(Util::class, 'scripts');
        $before  = $scripts->getValue();

        try {
            $this->widget()->load();
            $after = $scripts->getValue();
        } finally {
            $scripts->setValue(null, $before);
        }

        $chunks   = (new ScriptManifestLoader())->resolveEntryScripts('openregister', 'userDashboard') ?? ['openregister-user-dashboard'];
        $expected = array_map(static fn (string $chunk): string => 'openregister/js/'.$chunk, $chunks);
        $added    = array_slice($after['openregister'] ?? [], count($before['openregister'] ?? []));
        // Util also queues the app's translations the first time; only the bundle scripts matter here.
        $added = array_values(array_filter($added, static fn (string $path): bool => str_starts_with($path, 'openregister/js/')));

        self::assertSame($expected, $added);
    }

    /**
     * A leaf catalogue reporting these render-surface apps and these built bundles.
     *
     * @param array<int, string|null> $renderApps One entry per render-surface leaf.
     * @param string[]                $bundled    Apps that ship js/<app>-leaves.js.
     */
    private function leaves(array $renderApps, array $bundled): LeafClientBundlesInterface
    {
        $leaves = $this->createMock(LeafClientBundlesInterface::class);
        $leaves->method('renderSurfaceApps')->willReturn($renderApps);
        $leaves->method('hasLeafBundle')->willReturnCallback(static fn (string $appId): bool => in_array($appId, $bundled, true));
        return $leaves;
    }

    /**
     * An app manager reporting these apps enabled for the user.
     *
     * @param string[] $enabled Enabled apps.
     */
    private function appsEnabled(array $enabled): IAppManager
    {
        $apps = $this->createMock(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturnCallback(static fn (string $appId): bool => in_array($appId, $enabled, true));
        $apps->method('getAppWebPath')->willReturnCallback(static fn (string $appId): string => '/apps/'.$appId);
        $apps->method('getAppPath')->willReturn(sys_get_temp_dir().'/no-such-app-'.getmypid());
        $apps->method('getAppVersion')->willReturn('1.2.3');
        return $apps;
    }

    /**
     * Nextcloud calls load() on every Dashboard, also without the tile on the
     * layout: the leaf bundles are handed to the tile, never enqueued.
     */
    public function testLoadingHandsTheLeafBundlesToTheTileInsteadOfEnqueuingThem(): void
    {
        $handed = [];
        $state  = $this->createMock(IInitialState::class);
        $state->expects(self::once())->method('provideLazyInitialState')->willReturnCallback(
            static function (string $key, \Closure $value) use (&$handed): void {
                $handed[$key] = $value;
            }
        );

        $scripts = new ReflectionProperty(Util::class, 'scripts');
        $before  = $scripts->getValue();

        try {
            $this->widget(leaves: $this->leaves(['planninq'], ['planninq']), apps: $this->appsEnabled(['planninq']), state: $state)->load();
            $after = $scripts->getValue();
        } finally {
            $scripts->setValue(null, $before);
        }

        self::assertSame($before['planninq'] ?? [], $after['planninq'] ?? []);
        self::assertSame([IntegrationDashboardWidget::LEAF_SCRIPTS_STATE], array_keys($handed));

        $chunks   = (new ScriptManifestLoader())->resolveEntryScripts('planninq', 'leaves') ?? ['planninq-leaves'];
        $expected = array_map(static fn (string $chunk): string => '/apps/planninq/js/'.$chunk.'.js?v='.substr(md5('1.2.3'), 0, 8), $chunks);
        self::assertSame($expected, $handed[IntegrationDashboardWidget::LEAF_SCRIPTS_STATE]());
    }
}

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
    private function widget(?IURLGenerator $urls = null): IntegrationDashboardWidget
    {
        $l10n = $this->createMock(IL10N::class);
        $l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:'.$text);

        return new IntegrationDashboardWidget($l10n, $urls ?? $this->createMock(IURLGenerator::class));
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

        $chunks   = ScriptManifestLoader::resolveEntryScripts('openregister', 'userDashboard') ?? ['openregister-user-dashboard'];
        $expected = array_map(static fn (string $chunk): string => 'openregister/js/'.$chunk, $chunks);
        $added    = array_slice($after['openregister'] ?? [], count($before['openregister'] ?? []));
        // Util also queues the app's translations the first time; only the bundle scripts matter here.
        $added = array_values(array_filter($added, static fn (string $path): bool => str_starts_with($path, 'openregister/js/')));

        self::assertSame($expected, $added);
    }
}

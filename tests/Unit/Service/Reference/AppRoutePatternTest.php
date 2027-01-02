<?php

/**
 * Unit tests for AppRoutePattern.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Reference;

use OCA\OpenRegister\Service\Reference\AppRoutePattern;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */
final class AppRoutePatternTest extends TestCase
{
    private const UUID = '0b7a2c1e-5d0f-4f7e-9a2b-3c4d5e6f7a8b';

    public function testADeepLinkTemplateReadsTheIdentifier(): void
    {
        $pattern = AppRoutePattern::compile('/apps/dossiq/cases/{uuid}');

        self::assertSame('uuid', $pattern['identifier']);
        self::assertSame(['uuid' => self::UUID], AppRoutePattern::match($pattern, '/apps/dossiq/cases/'.self::UUID));
        self::assertSame(['uuid' => self::UUID], AppRoutePattern::match($pattern, '/index.php/apps/dossiq/cases/'.self::UUID));
        self::assertNull(AppRoutePattern::match($pattern, '/apps/dossiq/cases/'.self::UUID.'/extra'));
        self::assertNull(AppRoutePattern::match($pattern, '/apps/dossiq/cases'));
    }

    public function testAHashRoutedTemplateMatchesWithAndWithoutIndexPhp(): void
    {
        $pattern = AppRoutePattern::compile('/apps/decidiq/#/meetings/{uuid}');

        self::assertSame(['uuid' => self::UUID], AppRoutePattern::match($pattern, '/index.php/apps/decidiq/#/meetings/'.self::UUID));
        self::assertSame(['uuid' => self::UUID], AppRoutePattern::match($pattern, '/apps/decidiq/#/meetings/'.self::UUID));
    }

    public function testADetailRouteBindsRegisterAndSchemaFromThePath(): void
    {
        $pattern = AppRoutePattern::compile('/apps/opencatalogi/publications/:catalogSlug/:register/:schema/:id');

        self::assertSame('id', $pattern['identifier']);
        self::assertSame(
            ['catalogSlug' => 'woo', 'register' => 'publications', 'schema' => 'publication', 'id' => self::UUID],
            AppRoutePattern::match($pattern, '/apps/opencatalogi/publications/woo/publications/publication/'.self::UUID)
        );
    }

    public function testATemplateWithoutAnIdentifierDoesNotCompile(): void
    {
        self::assertNull(AppRoutePattern::compile('/apps/planninq/projects'));
        self::assertNull(AppRoutePattern::compile('/apps/planninq/projects/{project}'));
        self::assertNull(AppRoutePattern::compile('https://elsewhere.example/apps/x/{uuid}'));
    }

    public function testExtraPlaceholdersMatchOneSegmentAndTheQueryIdentifierIsRead(): void
    {
        $pattern = AppRoutePattern::compile('/apps/planninq/projects/{project}?task={uuid}');

        self::assertSame('uuid', $pattern['identifier']);
        self::assertSame(['project' => 'p-1', 'uuid' => self::UUID], AppRoutePattern::match($pattern, '/apps/planninq/projects/p-1?task='.self::UUID));
        self::assertNull(AppRoutePattern::match($pattern, '/apps/planninq/projects/a/b?task='.self::UUID));
    }

    /**
     * A page route without an identifier compiles when the caller allows it, and still matches.
     *
     * @return void
     */
    public function testPageRouteCompilesWithoutIdentifierThroughCompileAny(): void
    {
        self::assertNull(AppRoutePattern::compile('/apps/dossiq/cases'));

        $pattern = AppRoutePattern::compileAny('/apps/dossiq/cases/');
        self::assertNotNull($pattern);
        self::assertNull($pattern['identifier']);
        self::assertSame([], AppRoutePattern::match($pattern, '/index.php/apps/dossiq/cases'));
        self::assertNull(AppRoutePattern::match($pattern, '/apps/dossiq/cases/1'));
    }//end testPageRouteCompilesWithoutIdentifierThroughCompileAny()

    /**
     * A placeholder longer than PCRE's 32-character group name limit does not compile, instead of breaking the regex.
     *
     * @return void
     */
    public function testAPlaceholderLongerThan32CharactersDoesNotCompile(): void
    {
        self::assertNull(AppRoutePattern::compileAny('/apps/x/cases/{'.str_repeat('a', 33).'}'));
        self::assertNotNull(AppRoutePattern::compileAny('/apps/x/cases/{'.str_repeat('a', 32).'}'));
    }//end testAPlaceholderLongerThan32CharactersDoesNotCompile()
}

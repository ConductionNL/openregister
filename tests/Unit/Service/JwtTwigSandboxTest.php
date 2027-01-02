<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The sandbox every JWT payload template renders in, against a real Twig
 * environment: what builds a claim set works, anything else is refused.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\TwigSandboxFilters;
use OCA\OpenRegister\Service\JwtTwigSandbox;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\SecurityError;

#[CoversClass(JwtTwigSandbox::class)]
final class JwtTwigSandboxTest extends TestCase
{
    private function render(string $template, array $context = []): string
    {
        $twig = JwtTwigSandbox::environment(new ArrayLoader());

        return $twig->createTemplate($template)->render($context);
    }

    public function testAClaimSetBuildsWithTheAllowedTagsFiltersAndFunctions(): void
    {
        $template = '{% set claims = {"sub": sub}|merge({"n": max(1, 3)}) %}'
            . '{% if claims %}{{ claims|json_encode|raw }}{% endif %}'
            . '{% for k in claims|keys %}|{{ k|upper }}{% endfor %}';

        $this->assertSame('{"sub":"alice","n":3}|SUB|N', $this->render($template, ['sub' => 'alice']));
    }

    public function testATagOutsideTheListIsRefused(): void
    {
        $this->expectException(SecurityError::class);
        $this->render('{% macro m() %}x{% endmacro %}');
    }

    public function testAFunctionOutsideTheListIsRefused(): void
    {
        $this->expectException(SecurityError::class);
        $this->render('{{ source("x") }}');
    }

    public function testAMethodOnAnObjectIsRefused(): void
    {
        $this->expectException(SecurityError::class);
        $this->render('{{ obj.format("Y") }}', ['obj' => new \DateTimeImmutable('2026-01-01')]);
    }

    public function testThePolicyAllowsTheCommonFiltersThenTheClaimSetOnes(): void
    {
        $policy = JwtTwigSandbox::policy();
        $allowed = (new \ReflectionProperty($policy, 'allowedFilters'))->getValue($policy);

        $this->assertSame([...TwigSandboxFilters::COMMON, 'merge', 'keys', 'escape', 'raw', 'json_encode'], $allowed);
    }
}

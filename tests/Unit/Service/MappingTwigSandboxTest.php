<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The sandbox every mapping template renders in, against a real Twig
 * environment: the allowed tags, filters and functions work, anything else
 * is refused, and an app may add its own function names.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\MappingTwigSandbox;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\SecurityError;
use Twig\TwigFunction;

class MappingTwigSandboxTest extends TestCase
{
    private function render(string $template, array $context = [], array $contributed = [], array $functions = []): string
    {
        $twig = new Environment(new ArrayLoader(['t' => $template]));
        $twig->addExtension((new MappingTwigSandbox())->extension($contributed));
        foreach ($functions as $function) {
            $twig->addFunction($function);
        }

        return $twig->render('t', $context);
    }

    public function testTheSandboxIsOnForEveryTemplate(): void
    {
        self::assertTrue((new MappingTwigSandbox())->extension([])->isSandboxed());
    }

    public function testAllowedTagsAndFiltersRender(): void
    {
        $out = $this->render(
            '{% set n = name|trim|upper %}{% for x in list|sort %}{{ x }}{% endfor %}{% if n %}-{{ n }}{% endif %}',
            ['name' => ' ines ', 'list' => [3, 1, 2]]
        );

        self::assertSame('123-INES', $out);
    }

    public function testAllowedFunctionsRender(): void
    {
        self::assertSame('7', $this->render('{{ max(3, 7, 5) }}'));
    }

    public function testATagOutsideThePolicyIsRefused(): void
    {
        $this->expectException(SecurityError::class);
        $this->render('{% macro m() %}x{% endmacro %}');
    }

    public function testAFilterOutsideThePolicyIsRefused(): void
    {
        $this->expectException(SecurityError::class);
        $this->render('{{ name|capitalize }}', ['name' => 'ines']);
    }

    public function testAFunctionOutsideThePolicyIsRefused(): void
    {
        $this->expectException(SecurityError::class);
        $this->render("{{ constant('PHP_VERSION') }}");
    }

    public function testMethodCallsOnObjectsAreRefused(): void
    {
        $this->expectException(SecurityError::class);
        $this->render('{{ item.secret() }}', ['item' => new class {
            public function secret(): string
            {
                return 'leak';
            }
        }]);
    }

    public function testAContributedFunctionIsAllowedOnlyWhenNamed(): void
    {
        $shout = new TwigFunction('shout', static fn (string $text): string => $text.'!');

        self::assertSame('hoi!', $this->render('{{ shout("hoi") }}', [], ['shout'], [$shout]));

        $this->expectException(SecurityError::class);
        $this->render('{{ shout("hoi") }}', [], [], [$shout]);
    }
}

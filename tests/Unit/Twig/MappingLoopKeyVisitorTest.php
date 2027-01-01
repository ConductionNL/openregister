<?php

/**
 * Unit tests for the visitor that renames Twig's implicit loop key.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Twig
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Twig;

use OCA\OpenRegister\Twig\MappingLoopKeyVisitor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Node\Node;
use Twig\Node\TextNode;

/**
 * The visitor moves a loop's implicit key off `_key`, so a mapped `_key` field is not shadowed inside a loop.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md#requirement-the-mapping-language-closes-twigs-traps
 */
#[CoversClass(MappingLoopKeyVisitor::class)]
final class MappingLoopKeyVisitorTest extends TestCase
{

    /**
     * Render a template on an environment that has only this visitor.
     *
     * @param string               $template The template source.
     * @param array<string, mixed> $context  The render context.
     * @param bool                 $visitor  Whether to add the visitor.
     *
     * @return string The output.
     */
    private function render(string $template, array $context, bool $visitor=true): string
    {
        $env = new Environment(loader: new ArrayLoader(templates: ['t' => $template]), options: ['autoescape' => false]);
        if ($visitor === true) {
            $env->addNodeVisitor(visitor: new MappingLoopKeyVisitor());
        }

        return $env->render(name: 't', context: $context);

    }//end render()

    /**
     * The names it renames from and to.
     *
     * @return void
     */
    public function testTheRenamedKeyNamesAreKnown(): void
    {
        $this->assertSame(expected: '_key', actual: MappingLoopKeyVisitor::TWIG_LOOP_KEY);
        $this->assertSame(expected: '__mapping_loop_key', actual: MappingLoopKeyVisitor::LOOP_KEY);

    }//end testTheRenamedKeyNamesAreKnown()

    /**
     * Inside a loop without an explicit key, `_key` reads the context's field, not the loop index.
     *
     * @return void
     */
    public function testTheContextsKeyFieldIsNotShadowedInALoop(): void
    {
        $template = '{% for v in items %}{{ _key }}:{{ v }};{% endfor %}';
        $context  = ['_key' => 'record-7', 'items' => ['a', 'b']];

        $this->assertSame(expected: 'record-7:a;record-7:b;', actual: $this->render(template: $template, context: $context));
        // Without the visitor, Twig's own loop key wins: that is the trap the visitor closes.
        $this->assertSame(expected: '0:a;1:b;', actual: $this->render(template: $template, context: $context, visitor: false));

    }//end testTheContextsKeyFieldIsNotShadowedInALoop()

    /**
     * After the loop, the context's `_key` is still the field's value.
     *
     * @return void
     */
    public function testTheContextsKeyFieldSurvivesTheLoop(): void
    {
        $this->assertSame(
            expected: 'record-7',
            actual: $this->render(template: '{% for v in items %}{% endfor %}{{ _key }}', context: ['_key' => 'record-7', 'items' => [1, 2]])
        );

    }//end testTheContextsKeyFieldSurvivesTheLoop()

    /**
     * A loop that names its own key keeps it.
     *
     * @return void
     */
    public function testAnExplicitLoopKeyIsKept(): void
    {
        $this->assertSame(
            expected: 'x=1;y=2;',
            actual: $this->render(template: '{% for k, v in items %}{{ k }}={{ v }};{% endfor %}', context: ['items' => ['x' => 1, 'y' => 2]])
        );

    }//end testAnExplicitLoopKeyIsKept()

    /**
     * A node that is not a loop passes through unchanged, and leaving changes nothing.
     *
     * @return void
     */
    public function testOtherNodesAndLeavingAreUntouched(): void
    {
        $visitor = new MappingLoopKeyVisitor();
        $env     = new Environment(loader: new ArrayLoader());
        $text    = new TextNode('hello', 1);
        $plain   = new Node();

        $this->assertSame(expected: $text, actual: $visitor->enterNode(node: $text, env: $env));
        $this->assertSame(expected: $plain, actual: $visitor->leaveNode(node: $plain, env: $env));
        $this->assertSame(expected: 0, actual: $visitor->getPriority());

    }//end testOtherNodesAndLeavingAreUntouched()
}//end class

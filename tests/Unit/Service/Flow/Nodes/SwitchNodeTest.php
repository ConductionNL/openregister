<?php

/**
 * Unit tests for the switch flow node.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Flow\Nodes\LogicNodeBase;
use OCA\OpenRegister\Service\Flow\Nodes\SwitchNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The switch node: a pass-through gateway whose conditions live on its edges.
 *
 * @spec openspec/specs/flow-logic/spec.md
 */
#[CoversClass(SwitchNode::class)]
#[CoversClass(LogicNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCall::class)]
final class SwitchNodeTest extends TestCase
{

    /**
     * The node under test.
     *
     * @var SwitchNode
     */
    private SwitchNode $node;

    /**
     * Build the node with a translator that marks its output and a URL generator that echoes its arguments.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $l10n = $this->createMock(type: IL10N::class);
        $l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:'.$text);

        $urls = $this->createMock(type: IURLGenerator::class);
        $urls->method('imagePath')->willReturnCallback(
            static fn (string $app, string $image): string => '/'.$app.'/img/'.$image
        );

        $this->node = new SwitchNode(l10n: $l10n, urls: $urls);

    }//end setUp()

    /**
     * The step type is the switch id.
     *
     * @return void
     */
    public function testIdentifiesAsTheSwitchStep(): void
    {
        $this->assertSame(expected: 'openregister.switch', actual: $this->node->getId());

    }//end testIdentifiesAsTheSwitchStep()

    /**
     * Name and description go through the translator.
     *
     * @return void
     */
    public function testPaletteTextIsTranslated(): void
    {
        $this->assertSame(expected: 'nl:Switch', actual: $this->node->getDisplayName());
        $this->assertSame(
            expected: 'nl:Send the flow down one of several branches, chosen by the condition on each.',
            actual: $this->node->getDescription()
        );

    }//end testPaletteTextIsTranslated()

    /**
     * The icon is core's caret image.
     *
     * @return void
     */
    public function testIconIsTheCoreCaret(): void
    {
        $this->assertSame(expected: '/core/img/actions/caret.svg', actual: $this->node->getIcon());

    }//end testIconIsTheCoreCaret()

    /**
     * A switch declares no config keys and an empty form.
     *
     * @return void
     */
    public function testTakesNoConfigKeysAndAnEmptyForm(): void
    {
        $this->assertSame(expected: [], actual: $this->node->configKeys());
        $this->assertSame(expected: [], actual: $this->node->configForm());

    }//end testTakesNoConfigKeysAndAnEmptyForm()

    /**
     * Validation never throws, whatever the config holds.
     *
     * @return void
     */
    public function testValidateConfigAcceptsAnyConfigWithoutComplaint(): void
    {
        $this->node->validateConfig(config: []);
        $this->node->validateConfig(config: ['rules' => [['when' => 'x']]]);

        $this->addToAssertionCount(count: 1);

    }//end testValidateConfigAcceptsAnyConfigWithoutComplaint()

    /**
     * Items pass through untouched, and config on the node changes nothing.
     *
     * @return void
     */
    public function testExecuteReturnsTheItemsUnchangedAndIgnoresConfig(): void
    {
        $items = [FlowItems::item(json: ['n' => 1]), FlowItems::item(json: ['n' => 2])];

        $out = $this->node->execute(
            call: new FlowNodeCall(items: $items, config: ['rules' => [['drop' => true]]], context: ['run' => 'r1'])
        );

        $this->assertSame(expected: $items, actual: $out);

    }//end testExecuteReturnsTheItemsUnchangedAndIgnoresConfig()

    /**
     * No items in, no items out.
     *
     * @return void
     */
    public function testExecuteOnNoItemsReturnsNoItems(): void
    {
        $this->assertSame(expected: [], actual: $this->node->execute(call: new FlowNodeCall()));

    }//end testExecuteOnNoItemsReturnsNoItems()

    /**
     * The switch is a gateway, listed under logic.
     *
     * @return void
     */
    public function testIsAGatewayInTheLogicCategory(): void
    {
        $this->assertSame(expected: IFlowNodeTaxonomy::KIND_GATEWAY, actual: $this->node->getKind());
        $this->assertSame(expected: IFlowNodeTaxonomy::CATEGORY_LOGIC, actual: $this->node->getCategory());

    }//end testIsAGatewayInTheLogicCategory()

    /**
     * Available in the admin and user workflow scopes, and no other.
     *
     * @return void
     */
    public function testAvailableInAdminAndUserScopesOnly(): void
    {
        $this->assertTrue(condition: $this->node->isAvailableForScope(scope: IManager::SCOPE_ADMIN));
        $this->assertTrue(condition: $this->node->isAvailableForScope(scope: IManager::SCOPE_USER));
        $this->assertFalse(condition: $this->node->isAvailableForScope(scope: 99));

    }//end testAvailableInAdminAndUserScopesOnly()
}//end class

<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for BPMN interchange helpers only reached through a whole
 * export or import before: BpmnExportGraphBuilder::ncName (an XML NCName
 * from any text), BpmnImportPass::kindOf (start and end events named by
 * their definition, other events suffixed), BpmnExportGraph::processId and
 * BpmnExportDocument::extension.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DOMDocument;
use DOMElement;
use DOMXPath;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnExportDiagram;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnExportDocument;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnExportElements;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnExportGraph;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnExportGraphBuilder;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnImportPass;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnMappingReport;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnVocabulary;
use OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnExporter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BpmnHelpersDirectTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function names(): array
    {
        return [
            'a plain name is kept'              => ['Task_1', 'Task_1'],
            'dots and dashes are kept'          => ['a.b-c', 'a.b-c'],
            'spaces and signs become _'         => ['Zaak openen!', 'Zaak_openen_'],
            'surrounding space is trimmed'      => ['  stap  ', 'stap'],
            'a leading digit gets a prefix'     => ['9f1c-uuid', 'id_9f1c-uuid'],
            'a leading dash gets a prefix'      => ['-x', 'id_-x'],
            'a leading underscore is fine'      => ['_x', '_x'],
            'nothing becomes unnamed'           => ['', 'unnamed'],
            'only space becomes unnamed'        => ['   ', 'unnamed'],
            'each non ascii byte becomes _'     => ['één', '____n'],
        ];
    }

    #[DataProvider('names')]
    public function testAnyTextBecomesAnXmlName(string $value, string $expected): void
    {
        self::assertSame($expected, (new BpmnExportGraphBuilder())->ncName($value));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function kinds(): array
    {
        return [
            'a task is its element'            => ['<bpmn:serviceTask id="t"/>', 'serviceTask'],
            'a plain start event'              => ['<bpmn:startEvent id="s"/>', 'startEvent'],
            'a timer start event'              => ['<bpmn:startEvent id="s"><bpmn:timerEventDefinition/></bpmn:startEvent>', 'timerStartEvent'],
            'a message end event'              => ['<bpmn:endEvent id="e"><bpmn:messageEventDefinition/></bpmn:endEvent>', 'messageEndEvent'],
            'a terminate end event'            => ['<bpmn:endEvent id="e"><bpmn:terminateEventDefinition/></bpmn:endEvent>', 'terminateEndEvent'],
            'a conditional catch event'        => [
                '<bpmn:intermediateCatchEvent id="c"><bpmn:conditionalEventDefinition/></bpmn:intermediateCatchEvent>',
                'intermediateCatchEvent:conditional',
            ],
            'the first definition wins'        => [
                '<bpmn:boundaryEvent id="b"><bpmn:messageEventDefinition/><bpmn:timerEventDefinition/></bpmn:boundaryEvent>',
                'boundaryEvent:timer',
            ],
            'an unknown definition is ignored' => ['<bpmn:startEvent id="s"><bpmn:signalEventDefinition/></bpmn:startEvent>', 'startEvent'],
            'a nested definition is not read'  => [
                '<bpmn:subProcess id="p"><bpmn:startEvent id="s"><bpmn:timerEventDefinition/></bpmn:startEvent></bpmn:subProcess>',
                'subProcess',
            ],
        ];
    }

    #[DataProvider('kinds')]
    public function testTheKindOfAnElementNamesItsEventDefinition(string $xml, string $expected): void
    {
        $document = new DOMDocument();
        $document->loadXML('<bpmn:process xmlns:bpmn="'.FlowBpmnExporter::NS_BPMN.'">'.$xml.'</bpmn:process>');
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('bpmn', FlowBpmnExporter::NS_BPMN);
        $element = $document->documentElement->firstChild;
        self::assertInstanceOf(DOMElement::class, $element);

        self::assertSame($expected, (new BpmnImportPass($xpath, new BpmnMappingReport()))->kindOf($element));
    }

    public function testTheProcessIdIsPrefixedGraphId(): void
    {
        $graph = new BpmnExportGraph(
            id: 'flow_1',
            name: 'Zaak openen',
            elements: new BpmnExportElements(nodes: [], edges: []),
            diagram: new BpmnExportDiagram(boxes: [], routes: [])
        );

        self::assertSame('Process_flow_1', $graph->processId());
        self::assertSame('Zaak openen', $graph->name);
    }

    public function testAnExtensionElementIsInOurOwnNamespaceAndDetached(): void
    {
        $element = (new BpmnExportDocument('Definitions_1'))->extension('type', 'notify');

        self::assertSame(BpmnVocabulary::EXTENSION_NS, $element->namespaceURI);
        self::assertSame(BpmnVocabulary::EXTENSION_PREFIX.':type', $element->tagName);
        self::assertSame('notify', $element->textContent);
        self::assertNull($element->parentNode);
    }
}

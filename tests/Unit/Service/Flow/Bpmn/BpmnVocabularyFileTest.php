<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn;

use OCA\OpenRegister\Service\Flow\Bpmn\BpmnMappingReport;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnVocabulary;
use PHPUnit\Framework\TestCase;

/**
 * The mapping tables BpmnVocabulary reads from bpmn-vocabulary.json: the
 * export and import tables keep their rows, every approximated element says
 * what it becomes and what is lost, and every refused construct gives a reason.
 */
class BpmnVocabularyFileTest extends TestCase {

	public function testTheExportTableMapsEveryDeclaredNodeTypeToItsElement(): void {
		$export = BpmnVocabulary::exportTable();

		$this->assertCount(9, $export);
		$this->assertSame('startEvent', $export['openregister.trigger-manual']);
		$this->assertSame('exclusiveGateway', $export['openregister.route']);
		$this->assertSame('intermediateCatchEvent:timer', $export['openregister.wait']);
		$this->assertSame(BpmnVocabulary::FALLBACK, (new BpmnVocabulary())->elementFor(nodeType: 'openregister.unknown'));
	}

	public function testTheImportTableCarriesTheParallelGatewayWidening(): void {
		$import = BpmnVocabulary::importTable();

		$this->assertCount(10, $import);
		$this->assertSame('openregister.merge', $import['parallelGateway']);
		$this->assertSame('openregister.switch', $import['exclusiveGateway']);
	}

	public function testEveryRefusedConstructHasAReason(): void {
		foreach (['subProcess:event', 'compensation', 'transaction', 'collaboration', 'process:multiple'] as $construct) {
			$reason = BpmnVocabulary::refusal(construct: $construct);
			$this->assertNotSame('', $reason, $construct . ' needs a reason an author can act on');

			$reading = (new BpmnVocabulary())->readingFor(element: $construct);
			$this->assertSame(BpmnMappingReport::REFUSED, $reading['verdict']);
			$this->assertSame($reason, $reading['note']);
		}

		$this->assertStringStartsWith('the file declares more than one process', BpmnVocabulary::refusal(construct: 'process:multiple'));
		$this->assertSame('', BpmnVocabulary::refusal(construct: 'userTask'));
	}

	public function testEveryApproximatedElementSaysWhatItBecomesAndWhatIsLost(): void {
		$expected = [
			'userTask' => 'openregister.await-signal',
			'inclusiveGateway' => 'openregister.route',
			'terminateEndEvent' => 'openregister.end',
			'boundaryEvent' => '',
		];

		foreach ($expected as $element => $type) {
			$reading = (new BpmnVocabulary())->readingFor(element: $element);
			$this->assertSame(BpmnMappingReport::APPROXIMATED, $reading['verdict'], $element);
			$this->assertSame($type, $reading['type'], $element);
			$this->assertNotSame('', $reading['note'], $element . ' must say what is lost');
		}
	}
}//end class

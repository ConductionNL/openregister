<?php

/**
 * Unit tests for the two built-in nodes object actions need: transition and link-object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\HandoffException;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\LinkObjectNode;
use OCA\OpenRegister\Service\Flow\Nodes\TransitionNode;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectHandoffInterface;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

class TransitionAndLinkObjectNodeTest extends TestCase {

	private TransitionEngine&MockObject $engine;

	private ObjectService&MockObject $objects;

	private ObjectHandoffInterface&MockObject $handoffs;

	private IL10N&MockObject $l10n;

	protected function setUp(): void {
		parent::setUp();

		$this->engine = $this->createMock(TransitionEngine::class);
		$this->objects = $this->createMock(ObjectService::class);
		$this->handoffs = $this->createMock(ObjectHandoffInterface::class);
		$this->l10n = $this->createMock(IL10N::class);
		$this->l10n->method('t')->willReturnArgument(0);
	}//end setUp()

	/**
	 * The transition node.
	 *
	 * @return TransitionNode
	 */
	private function transition(): TransitionNode {
		return new TransitionNode($this->engine, new FlowNodePresentation($this->l10n, $this->createMock(IURLGenerator::class)));
	}//end transition()

	/**
	 * The link-object node.
	 *
	 * @return LinkObjectNode
	 */
	private function link(): LinkObjectNode {
		return new LinkObjectNode(new \OCA\OpenRegister\Service\Flow\Nodes\ObjectLinking(subjects: new \OCA\OpenRegister\Service\Flow\Nodes\LinkSubjects(l10n: $this->l10n, lookups: new \OCA\OpenRegister\Service\WriteCauseLookup()), ports: new \OCA\OpenRegister\Service\Flow\Nodes\LinkPorts(objects: $this->objects, handoffs: $this->handoffs)), $this->l10n, $this->createMock(IURLGenerator::class));
	}//end link()

	/**
	 * An item about a request object.
	 *
	 * @return array
	 */
	private function item(): array {
		return FlowItems::item(json: ['uuid' => 'req-1', 'title' => 'Aanvraag', 'reason' => 'complete', '@self' => ['register' => '3', 'schema' => '7']]);
	}//end item()

	/**
	 * An object.
	 *
	 * @param string $uuid The uuid.
	 * @param array  $data The data.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, array $data = []): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('3');
		$object->setSchema('7');
		$object->setObject($data);
		return $object;
	}//end object()

	public function testATransitionMovesTheItemsObjectWithRenderedData(): void {
		$this->engine->expects($this->once())->method('transition')
			->with('req-1', 'fulfil', ['grond' => 'complete'])
			->willReturn($this->object('req-1', ['status' => 'fulfilled']));

		$out = $this->transition()->execute(new FlowNodeCall(items: [$this->item()], config: ['action' => 'fulfil', 'data' => ['grond' => '{{reason}}']], context: []));

		$this->assertCount(1, $out);
	}//end testATransitionMovesTheItemsObjectWithRenderedData()

	public function testARefusedTransitionFailsTheStepWithTheEnginesMessage(): void {
		$this->engine->method('transition')->willThrowException(new RuntimeException('Guard "signed" refused the move.'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Guard "signed" refused the move.');

		$this->transition()->execute(new FlowNodeCall(items: [$this->item()], config: ['action' => 'fulfil'], context: []));
	}//end testARefusedTransitionFailsTheStepWithTheEnginesMessage()

	public function testATransitionStepMustNameItsAction(): void {
		$this->expectException(UnexpectedValueException::class);

		$this->transition()->validateConfig([]);
	}//end testATransitionStepMustNameItsAction()

	public function testATransitionMayMoveAnotherObject(): void {
		$this->engine->expects($this->once())->method('transition')->with('case-9', 'open', [])->willReturn($this->object('case-9'));

		$this->transition()->execute(new FlowNodeCall(items: [FlowItems::item(json: ['uuid' => 'req-1', 'case' => 'case-9'])], config: ['action' => 'open', 'object' => '{{case}}'], context: []));
	}//end testATransitionMayMoveAnotherObject()

	/**
	 * @spec openspec/specs/object-actions/spec.md#scenario-a-hand-over-without-its-target-app-fails-visibly
	 */
	public function testAHandOverWithoutItsTargetAppFailsVisibly(): void {
		$this->handoffs->method('execute')->with('3', '7', 'req-1', 'convert-to-case')
			->willThrowException(new HandoffException(errorCode: HandoffException::PROVIDER_UNAVAILABLE, message: 'No app implements Case.'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('not-available: No app implements Case.');

		$this->link()->execute(new FlowNodeCall(items: [$this->item()], config: ['handoff' => 'convert-to-case'], context: []));
	}//end testAHandOverWithoutItsTargetAppFailsVisibly()

	public function testAnyOtherHandOverRefusalFailsTheStepWithItsOwnMessage(): void {
		$this->handoffs->method('execute')
			->willThrowException(new HandoffException(errorCode: HandoffException::NOT_DECLARED, message: 'The schema declares no handoff convert-to-case.'));

		try {
			$this->link()->execute(new FlowNodeCall(items: [$this->item()], config: ['handoff' => 'convert-to-case'], context: []));
			$this->fail('the refused handoff did not fail the step');
		} catch (RuntimeException $e) {
			$this->assertSame('The schema declares no handoff convert-to-case.', $e->getMessage());
			$this->assertInstanceOf(HandoffException::class, $e->getPrevious());
		}
	}//end testAnyOtherHandOverRefusalFailsTheStepWithItsOwnMessage()

	public function testAHandOverOfAnItemThatNamesNoObjectFails(): void {
		$this->handoffs->expects($this->never())->method('execute');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The link step could not tell which object the item is.');

		$this->link()->execute(new FlowNodeCall(items: [FlowItems::item(json: ['title' => 'Zonder id'])], config: ['handoff' => 'convert-to-case'], context: []));
	}//end testAHandOverOfAnItemThatNamesNoObjectFails()

	public function testAHandOverCarriesTheHandoffsAnswer(): void {
		$this->handoffs->method('execute')->willReturn(['status' => 'executed', 'target' => ['uuid' => 'case-1']]);

		$out = $this->link()->execute(new FlowNodeCall(items: [$this->item()], config: ['handoff' => 'convert-to-case'], context: []));

		$this->assertSame('case-1', $out[0][FlowItems::JSON]['linked']['target']['uuid']);
	}//end testAHandOverCarriesTheHandoffsAnswer()

	public function testACreatedObjectIsLinkedIntoTheRelation(): void {
		$this->objects->method('find')->with(id: 'req-1')->willReturn($this->object('req-1', ['title' => 'Aanvraag', 'notes' => ['n-0']]));
		$saved = [];
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$saved): ObjectEntity {
				$args = [$object, $options->extend, $options->target->register, $options->target->schema, $options->uuid, $_rbac, $_multitenancy, $options->policy->silent, $options->policy->validation, $options->uploadedFiles, $options->actor->currentUser, $options->policy->failIfExists, $options->actor->unowned, $options->policy->dedupOverride, $options->actor->owner];
				$saved[] = $args;
				return $this->object('n-1', ['text' => 'x']);
			}
		);

		$this->link()->execute(new FlowNodeCall(items: [$this->item()], config: ['register' => 'notes', 'schema' => 'note', 'data' => ['text' => '{{title}}'], 'relation' => 'notes'], context: []));

		// saveObject(object, extend, register, schema, uuid): the mock sees them by position.
		$this->assertSame(['text' => 'Aanvraag'], $saved[0][0]);
		$this->assertSame('note', $saved[0][3]);
		$this->assertSame(['n-0', 'n-1'], $saved[1][0]['notes']);
		$this->assertSame('req-1', $saved[1][4]);
	}//end testACreatedObjectIsLinkedIntoTheRelation()

	public function testTheLinkStepsConfigForm(): void {
		$this->assertSame(
			[
				[
					'key' => 'register',
					'label' => 'Register',
					'type' => 'select',
					'help' => 'Create mode: the register the new object is created in. Name a register and schema, or a handoff, not both.',
					'optionsFrom' => '/apps/openregister/api/v1/registers',
				],
				[
					'key' => 'schema',
					'label' => 'Schema',
					'type' => 'select',
					'help' => 'Create mode: the schema of the new object. Its properties are edited in the JSON pane as "data"; '
						. 'placeholders such as {{uuid}} are filled in from each item.',
					'optionsFrom' => '/apps/openregister/api/v1/schemas',
				],
				[
					'key' => 'relation',
					'label' => 'Link through property',
					'type' => 'text',
					'help' => 'Create mode: the property of the item\'s object that receives the new object\'s uuid. Leave empty to create without linking.',
				],
				[
					'key' => 'handoff',
					'label' => 'Handoff',
					'type' => 'text',
					'help' => 'Handoff mode: the key of a handoff the item\'s schema declares. A handoff whose app is not installed fails the step.',
				],
			],
			$this->link()->configForm()
		);
	}//end testTheLinkStepsConfigForm()

	public function testALinkStepNamesExactlyOneMode(): void {
		$node = $this->link();

		foreach ([[], ['handoff' => 'x', 'register' => 'r', 'schema' => 's']] as $config) {
			try {
				$node->validateConfig($config);
				$this->fail('Accepted ' . json_encode($config));
			} catch (UnexpectedValueException) {
				$this->addToAssertionCount(1);
			}
		}

		$node->validateConfig(['handoff' => 'x']);
		$node->validateConfig(['register' => 'r', 'schema' => 's']);
	}//end testALinkStepNamesExactlyOneMode()

	public function testALinkStepRefusesDataThatIsNotAnObject(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('"data" must be an object.');

		$this->link()->validateConfig(['register' => 'r', 'schema' => 's', 'data' => 'text']);
	}//end testALinkStepRefusesDataThatIsNotAnObject()

	public function testTheLinkStepForm(): void {
		$form = $this->link()->configForm();

		$this->assertSame(['register', 'schema', 'relation', 'handoff'], array_column($form, 'key'));
		$this->assertSame(['select', 'select', 'text', 'text'], array_column($form, 'type'));
		$this->assertSame(
			['/apps/openregister/api/v1/registers', '/apps/openregister/api/v1/schemas'],
			array_column($form, 'optionsFrom')
		);
		$this->assertSame(['Register', 'Schema', 'Link through property', 'Handoff'], array_column($form, 'label'));
		$this->assertStringStartsWith('Create mode: the register', $form[0]['help']);
		$this->assertStringEndsWith('fails the step.', $form[3]['help']);
	}//end testTheLinkStepForm()
}//end class

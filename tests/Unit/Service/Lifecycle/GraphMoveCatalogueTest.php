<?php

/**
 * OpenRegister GraphMoveCatalogue
 *
 * Reads a lifecycle graph's forms, side moves and reopen declaration, checks
 * the values a move's form accepts, and picks a reopen target among siblings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Lifecycle\GraphMoveCatalogue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\GraphMoveCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Exception\InvalidTransitionInputException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\GraphMoveForms::class)]
class GraphMoveCatalogueTest extends TestCase {

	/**
	 * The catalogue under test.
	 *
	 * @var GraphMoveCatalogue
	 */
	private GraphMoveCatalogue $catalogue;

	/**
	 * Build the catalogue.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->catalogue = new GraphMoveCatalogue();
	}//end setUp()

	/**
	 * A form keeps only named properties, and only required ones it declares.
	 *
	 * @return void
	 */
	public function testAFormKeepsOnlyNamedPropertiesAndTheirRequiredSubset(): void {
		$form = $this->catalogue->form(
			form: ['properties' => ['reason', '', 7, 'note'], 'required' => ['reason', 'unknown', 3]]
		);

		self::assertSame(['properties' => ['reason', 'note'], 'required' => ['reason']], $form);
	}//end testAFormKeepsOnlyNamedPropertiesAndTheirRequiredSubset()

	/**
	 * Anything that is not a form with at least one named property is no form.
	 *
	 * @return void
	 */
	public function testSomethingThatIsNotAFormIsNoForm(): void {
		self::assertNull($this->catalogue->form(form: null));
		self::assertNull($this->catalogue->form(form: 'reason'));
		self::assertNull($this->catalogue->form(form: ['properties' => 'reason']));
		self::assertNull($this->catalogue->form(form: ['properties' => ['', 1]]));
	}//end testSomethingThatIsNotAFormIsNoForm()

	/**
	 * A graph declares forms on the move, on its reopen, or on a side move.
	 *
	 * @return void
	 */
	public function testAGraphDeclaresFormsWhereverOneIsDeclared(): void {
		$form = ['properties' => ['reason']];

		self::assertTrue($this->catalogue->declaresForms(graph: ['form' => $form]));
		self::assertTrue($this->catalogue->declaresForms(graph: ['reopen' => ['form' => $form]]));
		self::assertTrue($this->catalogue->declaresForms(graph: ['sideMoves' => ['suspend' => ['field' => 'suspended', 'form' => $form]]]));
		self::assertFalse($this->catalogue->declaresForms(graph: ['reopen' => [], 'sideMoves' => ['suspend' => ['field' => 'suspended']]]));
		self::assertFalse($this->catalogue->declaresForms(graph: []));
	}//end testAGraphDeclaresFormsWhereverOneIsDeclared()

	/**
	 * A form declared `on: final` applies only to a move into a final state.
	 *
	 * @return void
	 */
	public function testAFinalOnlyFormAppliesOnlyToAFinalMove(): void {
		$graph = ['form' => ['on' => 'final', 'properties' => ['outcome'], 'required' => ['outcome']]];

		self::assertNull($this->catalogue->moveForm(graph: $graph, targetFinal: false));
		self::assertSame(['properties' => ['outcome'], 'required' => ['outcome']], $this->catalogue->moveForm(graph: $graph, targetFinal: true));

		$any = ['form' => ['properties' => ['note']]];
		self::assertSame(['properties' => ['note'], 'required' => []], $this->catalogue->moveForm(graph: $any, targetFinal: false));
	}//end testAFinalOnlyFormAppliesOnlyToAFinalMove()

	/**
	 * A side move whose flag is set freezes the graph; an unset flag does not.
	 *
	 * @return void
	 */
	public function testASetSideMoveFlagFreezesTheGraph(): void {
		$graph = ['sideMoves' => ['suspend' => ['field' => 'suspended'], 'resume' => ['field' => 'suspended', 'set' => false]]];

		self::assertTrue($this->catalogue->frozen(graph: $graph, data: ['suspended' => true]));
		self::assertFalse($this->catalogue->frozen(graph: $graph, data: ['suspended' => false]));
		self::assertFalse($this->catalogue->frozen(graph: $graph, data: ['suspended' => 'yes']));
		self::assertFalse($this->catalogue->frozen(graph: [], data: ['suspended' => true]));
	}//end testASetSideMoveFlagFreezesTheGraph()

	/**
	 * On a running object only the side moves that change its flag, and the field-less ones, are offered.
	 *
	 * @return void
	 */
	public function testARunningObjectIsOfferedTheMovesThatChangeIt(): void {
		$graph = [
			'sideMoves' => [
				'suspend' => ['field' => 'suspended', 'label' => 'Suspend', 'form' => ['properties' => ['reason'], 'required' => ['reason']]],
				'resume' => ['field' => 'suspended', 'set' => false],
				'remind' => ['label' => ''],
				''  => ['field' => 'ignored'],
				'broken' => 'not a side move',
			],
		];

		$candidates = $this->catalogue->sideMoveCandidates(graph: $graph, data: ['suspended' => false], current: 'intake');

		self::assertSame(['suspend', 'remind'], array_column(array_column($candidates, 'published'), 'action'));

		$suspend = $candidates[0];
		self::assertSame(['suspended' => true], $suspend['write']);
		self::assertSame('intake', $suspend['published']['to']);
		self::assertSame('Suspend', $suspend['published']['label']);
		self::assertNull($suspend['published']['requires']);
		self::assertSame([['field' => 'reason', 'required' => true]], $suspend['published']['inputs']);
		self::assertSame(['properties' => ['reason'], 'required' => ['reason']], $suspend['form']);

		$remind = $candidates[1];
		self::assertSame([], $remind['write']);
		self::assertSame('remind', $remind['published']['label']);
		self::assertSame([], $remind['published']['inputs']);
		self::assertNull($remind['form']);
	}//end testARunningObjectIsOfferedTheMovesThatChangeIt()

	/**
	 * A frozen object is offered only the move that unfreezes it.
	 *
	 * @return void
	 */
	public function testAFrozenObjectIsOfferedOnlyTheMoveThatUnfreezesIt(): void {
		$graph = [
			'sideMoves' => [
				'suspend' => ['field' => 'suspended'],
				'resume' => ['field' => 'suspended', 'set' => false, 'label' => 'Resume'],
				'remind' => [],
			],
		];

		$candidates = $this->catalogue->sideMoveCandidates(graph: $graph, data: ['suspended' => true], current: 'review');

		self::assertCount(1, $candidates);
		self::assertSame('resume', $candidates[0]['published']['action']);
		self::assertSame('Resume', $candidates[0]['published']['label']);
		self::assertSame(['suspended' => false], $candidates[0]['write']);
	}//end testAFrozenObjectIsOfferedOnlyTheMoveThatUnfreezesIt()

	/**
	 * A reopen declaration gets its defaults where it leaves something out or gets it wrong.
	 *
	 * @return void
	 */
	public function testAReopenGetsItsDefaults(): void {
		self::assertNull($this->catalogue->reopen(graph: []));
		self::assertNull($this->catalogue->reopen(graph: ['reopen' => true]));

		self::assertSame(
			['to' => 'first', 'requires' => GraphMoveCatalogue::REOPEN_REQUIRES, 'label' => 'Reopen', 'form' => null],
			$this->catalogue->reopen(graph: ['reopen' => ['requires' => '  ', 'label' => '']])
		);
		self::assertSame(
			['to' => 'first', 'requires' => GraphMoveCatalogue::REOPEN_REQUIRES, 'label' => 'Reopen', 'form' => null],
			$this->catalogue->reopen(graph: ['reopen' => ['requires' => 5, 'label' => 5]])
		);
	}//end testAReopenGetsItsDefaults()

	/**
	 * A complete reopen declaration is read as written.
	 *
	 * @return void
	 */
	public function testAReopenIsReadAsWritten(): void {
		$reopen = $this->catalogue->reopen(
			graph: ['reopen' => ['to' => ['phase' => 'review'], 'requires' => 'reopen-case', 'label' => 'Heropenen', 'form' => ['properties' => ['why']]]]
		);

		self::assertSame(
			['to' => ['phase' => 'review'], 'requires' => 'reopen-case', 'label' => 'Heropenen', 'form' => ['properties' => ['why'], 'required' => []]],
			$reopen
		);
	}//end testAReopenIsReadAsWritten()

	/**
	 * `first` reopens into the first sibling; nothing to reopen into is null.
	 *
	 * @return void
	 */
	public function testFirstReopensIntoTheFirstSibling(): void {
		$first = $this->sibling(uuid: 'a', data: []);
		$second = $this->sibling(uuid: 'b', data: []);

		self::assertSame($first, $this->catalogue->reopenTarget(target: 'first', siblings: [$first, $second]));
		self::assertNull($this->catalogue->reopenTarget(target: 'first', siblings: []));
	}//end testFirstReopensIntoTheFirstSibling()

	/**
	 * A uuid target picks that sibling; an empty or unknown uuid picks none.
	 *
	 * @return void
	 */
	public function testAUuidTargetPicksThatSibling(): void {
		$first = $this->sibling(uuid: 'a', data: []);
		$second = $this->sibling(uuid: 'b', data: []);

		self::assertSame($second, $this->catalogue->reopenTarget(target: 'b', siblings: [$first, $second]));
		self::assertNull($this->catalogue->reopenTarget(target: 'c', siblings: [$first, $second]));
		self::assertNull($this->catalogue->reopenTarget(target: '', siblings: [$first, $second]));
	}//end testAUuidTargetPicksThatSibling()

	/**
	 * A property target picks the first sibling holding every property strictly.
	 *
	 * @return void
	 */
	public function testAPropertyTargetPicksTheSiblingThatHoldsEveryProperty(): void {
		$intake = $this->sibling(uuid: 'a', data: ['phase' => 'intake', 'order' => 1]);
		$review = $this->sibling(uuid: 'b', data: ['phase' => 'review', 'order' => 2]);

		self::assertSame($review, $this->catalogue->reopenTarget(target: ['phase' => 'review', 'order' => 2], siblings: [$intake, $review]));
		self::assertNull($this->catalogue->reopenTarget(target: ['phase' => 'review', 'order' => '2'], siblings: [$intake, $review]));
		self::assertNull($this->catalogue->reopenTarget(target: ['missing' => 'x'], siblings: [$intake, $review]));
		self::assertNull($this->catalogue->reopenTarget(target: [], siblings: [$intake, $review]));
		self::assertNull($this->catalogue->reopenTarget(target: 42, siblings: [$intake, $review]));
	}//end testAPropertyTargetPicksTheSiblingThatHoldsEveryProperty()

	/**
	 * Malformed side moves are left out; a blank field is none and a blank label is the name.
	 *
	 * @return void
	 */
	public function testMalformedSideMovesAreLeftOutAndBlankKeysFallBack(): void {
		$graph = [
			'sideMoves' => [
				0 => ['field' => 'x'],
				'' => ['field' => 'y'],
				'broken' => 'not-a-declaration',
				'retitle' => ['field' => '', 'label' => ''],
				'hold' => ['field' => 'held', 'label' => 7, 'set' => 'yes'],
			],
		];

		$candidates = $this->catalogue->sideMoveCandidates(graph: $graph, data: ['held' => true], current: 'running');

		self::assertSame(['retitle', 'hold'], array_map(static fn (array $c): string => $c['published']['action'], $candidates));
		self::assertSame('retitle', $candidates[0]['published']['label']);
		self::assertSame([], $candidates[0]['write']);
		self::assertSame('hold', $candidates[1]['published']['label']);
		self::assertSame(['held' => false], $candidates[1]['write']);
		self::assertSame([], $this->catalogue->sideMoveCandidates(graph: ['sideMoves' => 'none'], data: [], current: 'running'));
	}//end testMalformedSideMovesAreLeftOutAndBlankKeysFallBack()

	/**
	 * A declared requirement is kept as written, surrounding blanks included.
	 *
	 * @return void
	 */
	public function testADeclaredRequirementIsKeptUntrimmed(): void {
		self::assertSame(' reopen-case ', $this->catalogue->reopen(graph: ['reopen' => ['requires' => ' reopen-case ']])['requires']);
	}//end testADeclaredRequirementIsKeptUntrimmed()

	/**
	 * A sibling object.
	 *
	 * @param string               $uuid The uuid.
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntity
	 */
	private function sibling(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($data);
		return $entity;
	}//end sibling()
}//end class

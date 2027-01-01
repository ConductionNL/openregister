<?php

/**
 * Unit test for ObjectRelationsProvenance.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectDerivation;
use OCA\OpenRegister\Controller\Support\ObjectRelationsProvenance;
use OCA\OpenRegister\Controller\Support\ObjectRelationsRecorder;
use OCA\OpenRegister\Controller\Support\ObjectRelationsRequest;
use OCA\OpenRegister\Controller\Support\ProseReference;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Service\Relation\ObjectRelationServiceInterface;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The answers to a recorded prose reference and to a derive.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectRelationsProvenance::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectRelationsRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectRelationsRequest::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectDerivation::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ProseReference::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DerivedLineage::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\ProseMention::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\ProvenanceLink::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\Derivation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationEndpoint::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectRelation::class)]
class ObjectRelationsProvenanceTest extends TestCase {
	private function provenance(ObjectRelationServiceInterface $relations): ObjectRelationsProvenance {
		$request = $this->createMock(IRequest::class);
		$recorder = new ObjectRelationsRecorder(relations: $relations, params: new ObjectRelationsRequest(request: $request));

		return new ObjectRelationsProvenance(relations: $relations, recorder: $recorder);
	}

	private function reference(): ProseReference {
		$source = new ObjectEntity();
		$source->setUuid('s');
		$far = new ObjectEntity();
		$far->setUuid('f');

		return new ProseReference(source: $source, far: $far, anchor: 'a-1');
	}

	public function testANewMentionIsAnswered201WithItsRows(): void {
		$relations = $this->createMock(ObjectRelationServiceInterface::class);
		$relations->method('recordProseReference')->willReturn([new ObjectRelation()]);
		$relations->method('render')->willReturn(['uuid' => 'r-1']);

		$answer = $this->provenance($relations)->proseAnswer(reference: $this->reference());

		$this->assertSame(201, $answer->getStatus());
		$this->assertSame(['results' => [['uuid' => 'r-1']], 'total' => 1], $answer->getData());
	}

	public function testAMentionThatWasAlreadyThereIsAnswered200WithNoRows(): void {
		$relations = $this->createMock(ObjectRelationServiceInterface::class);
		$relations->method('recordProseReference')->willReturn([]);

		$answer = $this->provenance($relations)->proseAnswer(reference: $this->reference());

		$this->assertSame(200, $answer->getStatus());
		$this->assertSame(['results' => [], 'total' => 0], $answer->getData());
	}

	public function testARefusedDeriveIsA422WithItsReason(): void {
		$derivation = new ObjectDerivation(source: new ObjectEntity(), register: 'r', schema: 's');

		$answer = $this->provenance($this->createMock(ObjectRelationServiceInterface::class))->derivedAnswer(derivation: $derivation, derived: 'No such field');

		$this->assertSame(422, $answer->getStatus());
		$this->assertSame(['error' => 'No such field'], $answer->getData());
	}

	public function testADeriveThatInheritedSomethingIsRecordedAsADerivation(): void {
		$created = new ObjectEntity();
		$created->setUuid('c');
		$relations = $this->createMock(ObjectRelationServiceInterface::class);
		$relations->expects($this->once())->method('recordDerived')->willReturn(new ObjectRelation());
		$relations->expects($this->never())->method('recordSplit');
		$relations->method('render')->willReturn(['uuid' => 'r-d']);
		$derivation = new ObjectDerivation(source: new ObjectEntity(), register: 'r', schema: 's');

		$answer = $this->provenance($relations)->derivedAnswer(
			derivation: $derivation,
			derived: ['created' => $created, 'inherited' => ['title'], 'link' => ['entry' => 'e-1', 'type' => 'derivedFrom']]
		);

		$this->assertSame(201, $answer->getStatus());
		$this->assertSame(['uuid' => 'r-d'], $answer->getData()['relation']);
	}

	public function testADeriveThatInheritedNothingIsRecordedAsASplit(): void {
		$created = new ObjectEntity();
		$created->setUuid('c');
		$relations = $this->createMock(ObjectRelationServiceInterface::class);
		$relations->expects($this->once())->method('recordSplit')->willReturn(new ObjectRelation());
		$relations->expects($this->never())->method('recordDerived');
		$relations->method('render')->willReturn(['uuid' => 'r-s']);
		$derivation = new ObjectDerivation(source: new ObjectEntity(), register: 'r', schema: 's');

		$answer = $this->provenance($relations)->derivedAnswer(
			derivation: $derivation,
			derived: ['created' => $created, 'inherited' => [], 'link' => ['entry' => 'e-1', 'type' => 'splitFrom']]
		);

		$this->assertSame(201, $answer->getStatus());
	}
}

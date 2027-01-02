<?php

/**
 * Unit test for ObjectRelationsRecorder.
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

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\ObjectRelationsRecorder;
use OCA\OpenRegister\Controller\Support\ObjectRelationsRequest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Service\Relation\ExternalLink;
use OCA\OpenRegister\Service\Relation\ObjectRelationServiceInterface;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Writing and rendering the rows of an object's own relations.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectRelationsRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectRelationsRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\ExternalLink::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationEndpoint::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectRelation::class)]
class ObjectRelationsRecorderTest extends TestCase {
	private function recorder(ObjectRelationServiceInterface $relations, array $params=[]): ObjectRelationsRecorder {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default)
		);

		return new ObjectRelationsRecorder(relations: $relations, params: new ObjectRelationsRequest(request: $request));
	}

	public function testAnObjectOwnsTheRowsItCarries(): void {
		$relations = $this->createMock(ObjectRelationServiceInterface::class);
		$relations->method('relationsFor')->willReturn([['uuid' => 'r-1'], ['uuid' => 'r-2']]);
		$recorder = $this->recorder($relations);

		$this->assertTrue($recorder->ownsRelation(objectUuid: 'o', relationId: 'r-2'));
		$this->assertFalse($recorder->ownsRelation(objectUuid: 'o', relationId: 'r-9'));
	}

	public function testAnExternalLinkIsAnsweredWith201AndTheRenderedRow(): void {
		$object = new ObjectEntity();
		$object->setUuid('o-1');
		$row    = new ObjectRelation();
		$relations = $this->createMock(ObjectRelationServiceInterface::class);
		$relations->expects($this->once())->method('addExternalLink')
			->with(
				$this->anything(),
				$this->callback(static fn (ExternalLink $link): bool => $link->url === 'https://example.com/a' && $link->title === 'A page')
			)
			->willReturn($row);
		$relations->method('render')->willReturn(['uuid' => 'r-new']);

		$answer = $this->recorder($relations, ['title' => 'A page'])->addExternalLink(object: $object, url: 'https://example.com/a');

		$this->assertSame(201, $answer->getStatus());
		$this->assertSame(['uuid' => 'r-new'], $answer->getData());
	}

	public function testAnAddressTheStoreRefusesIsA422WithItsReason(): void {
		$relations = $this->createMock(ObjectRelationServiceInterface::class);
		$relations->method('addExternalLink')->willThrowException(new InvalidArgumentException('Not a URL'));

		$answer = $this->recorder($relations)->addExternalLink(object: new ObjectEntity(), url: 'nope');

		$this->assertSame(422, $answer->getStatus());
		$this->assertSame(['error' => 'Not a URL'], $answer->getData());
	}
}

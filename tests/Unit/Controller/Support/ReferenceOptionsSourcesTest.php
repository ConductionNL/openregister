<?php

/**
 * ReferenceOptionsSources reads the stored record for a reference-options ask, and the option page, failing soft.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Exception;
use OCA\OpenRegister\Controller\Support\ReferenceOptionsAsk;
use OCA\OpenRegister\Controller\Support\ReferenceOptionsSources;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Schemas\ReferenceOptionsReaderInterface;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(ReferenceOptionsSources::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(ReferenceOptionsAsk::class)]
#[UsesClass(ListQuery::class)]
class ReferenceOptionsSourcesTest extends TestCase {

	private LoggerInterface&MockObject $logger;

	private ObjectOperationsInterface&MockObject $search;

	private ReferenceOptionsReaderInterface&MockObject $reader;

	private function ask(): ReferenceOptionsAsk {
		return new ReferenceOptionsAsk('uuid-1', 'reg', 'case', 'handler');
	}

	private function sources(\Closure $lookup): ReferenceOptionsSources {
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->search = $this->createMock(ObjectOperationsInterface::class);
		$this->reader = $this->createMock(ReferenceOptionsReaderInterface::class);

		return new ReferenceOptionsSources($this->logger, $lookup, $this->search, $this->reader);
	}

	public function testTheStoredRecordIsTheDataOfTheLookedUpObject(): void {
		$object = new ObjectEntity();
		$object->setObject(['title' => 'Zaak']);

		$this->assertSame('Zaak', $this->sources(static fn (): ObjectEntity => $object)->storedRecord($this->ask())['title']);
		$this->assertSame([], $this->sources(static fn (): ?ObjectEntity => null)->storedRecord($this->ask()), 'nothing stored reads as an empty record');
	}

	public function testALookupFailureFallsBackToTheDraftAlone(): void {
		$sources = $this->sources(static fn () => throw new Exception('gone'));
		$this->logger->expects($this->once())->method('debug')->with($this->stringContains('using the draft alone'));

		$this->assertSame([], $sources->storedRecord($this->ask()));
	}

	public function testAnAmbiguousLookupIsNotSwallowed(): void {
		$sources = $this->sources(static fn () => throw new MultipleObjectsReturnedException('two'));

		$this->expectException(MultipleObjectsReturnedException::class);

		$sources->storedRecord($this->ask());
	}

	public function testTheOptionsAreSearchedInThePlansTargetRegisterAndSchema(): void {
		$sources = $this->sources(static fn () => null);
		$this->reader->method('limitFor')->with('25')->willReturn(25);
		$this->reader->method('queryFor')->willReturn(['_search' => 'x']);
		$this->search->expects($this->once())->method('setRegister')->with('target-reg');
		$this->search->expects($this->once())->method('setSchema')->with('person');
		$this->search->expects($this->once())->method('searchObjectsPaginated')->with(['_search' => 'x'])->willReturn(['results' => [1], 'total' => 1]);

		$page = $sources->options($this->ask(), ['target' => ['register' => 'target-reg', 'schema' => 'person']], '25', '5');

		$this->assertSame(['results' => [1], 'total' => 1], $page);
	}

	public function testATargetWithoutARegisterSearchesTheAskingRegisterAndAFailureAnswersNull(): void {
		$sources = $this->sources(static fn () => null);
		$this->reader->method('limitFor')->willReturn(10);
		$this->reader->method('queryFor')->willReturn([]);
		$this->search->expects($this->once())->method('setRegister')->with('reg');
		$this->search->method('searchObjectsPaginated')->willThrowException(new Exception('search down'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('reference-options read failed'));

		$this->assertNull($sources->options($this->ask(), ['target' => ['schema' => 'person']], null, null));
	}
}

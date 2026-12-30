<?php

/**
 * ReferenceOptionsAnswer::answer for an unfiltered reference property.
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

use OCA\OpenRegister\Controller\Support\ReferenceOptionsAnswer;
use OCA\OpenRegister\Controller\Support\ReferenceOptionsAsk;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An unknown property or one without a target schema is 422; otherwise the target table is searched one page at a time.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ReferenceOptionsAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ReferenceOptionsAsk::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyVocabularyException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ReferenceFilterDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ReferenceFilterException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ReferenceOptionsReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ReferenceOptionsReaders::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ReferencePick::class)]
#[UsesClass(\OCA\OpenRegister\Support\FilterParams::class)]
class ReferenceOptionsAnswerTest extends TestCase {
	/**
	 * The search double.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $search;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The request parameters.
	 *
	 * @var array
	 */
	private array $params = [];

	protected function setUp(): void {
		$this->search = $this->createMock(ObjectOperationsInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function answer(?\Closure $lookup = null): ReferenceOptionsAnswer {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => ($this->params[$key] ?? $default)
		);
		return new ReferenceOptionsAnswer($request, $this->logger, $lookup ?? static fn (): ?ObjectEntity => null, $this->search);
	}

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'owner' => ['type' => 'string', '$ref' => 'person', 'register' => 'crm'],
				'note'  => ['type' => 'string'],
			]
		);
		return $schema;
	}

	private function ask(string $property): ReferenceOptionsAsk {
		return new ReferenceOptionsAsk('u-1', 'zaken', 'zaak', $property);
	}

	public function testAnUnknownPropertyIs422(): void {
		$response = $this->answer()->answer($this->ask('missing'), $this->schema());
		$this->assertSame(422, $response->getStatus());
		$this->assertSame("There is no property 'missing' on this schema to read options for.", $response->getData()['message']);
	}

	public function testAPropertyWithoutATargetSchemaIs422(): void {
		$this->search->expects($this->never())->method('searchObjectsPaginated');
		$response = $this->answer()->answer($this->ask('note'), $this->schema());
		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['message' => "'note' does not name a schema to read options from."], $response->getData());
	}

	public function testTheTargetTableIsSearchedOnePageAtATime(): void {
		$this->params = ['_limit' => '5', '_offset' => '10'];
		$this->search->expects($this->once())->method('setRegister')->with('crm');
		$this->search->expects($this->once())->method('setSchema')->with('person');
		$this->search->expects($this->once())->method('searchObjectsPaginated')
			->with($this->callback(static fn (array $query): bool => $query['_limit'] === 5 && $query['_offset'] === 10))
			->willReturn(['results' => [['id' => 'p-1']], 'total' => 1]);

		$response = $this->answer()->answer($this->ask('owner'), $this->schema());
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			['results' => [['id' => 'p-1']], 'total' => 1, 'filtered' => false, 'filter' => [], 'needs' => []],
			$response->getData()
		);
	}

	public function testATargetWithoutItsOwnRegisterReadsTheAskedOne(): void {
		$schema = new Schema();
		$schema->setProperties(['owner' => ['type' => 'string', '$ref' => 'person']]);
		$this->search->expects($this->once())->method('setRegister')->with('zaken');
		$this->search->method('searchObjectsPaginated')->willReturn([]);
		$this->assertSame(200, $this->answer()->answer($this->ask('owner'), $schema)->getStatus());
	}

	public function testAFailingSearchIsLoggedAnd500(): void {
		$this->search->method('searchObjectsPaginated')->willThrowException(new RuntimeException('index down'));
		$this->logger->expects($this->once())->method('warning');

		$response = $this->answer()->answer($this->ask('owner'), $this->schema());
		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['message' => 'The options for this field could not be read.'], $response->getData());
	}

	public function testAMissingStoredRecordFallsBackToTheDraft(): void {
		$this->logger->expects($this->once())->method('debug');
		$this->search->method('searchObjectsPaginated')->willReturn([]);
		$lookup = static fn (): ObjectEntity => throw new RuntimeException('not stored yet');
		$this->assertSame(200, $this->answer($lookup)->answer($this->ask('owner'), $this->schema())->getStatus());
	}

	public function testAnAmbiguousStoredRecordIsNotSwallowed(): void {
		$lookup = static fn (): ObjectEntity => throw new MultipleObjectsReturnedException('two');
		$this->expectException(MultipleObjectsReturnedException::class);
		$this->answer($lookup)->answer($this->ask('owner'), $this->schema());
	}

	/**
	 * With the organisation not chosen, the contact options are empty: the
	 * contact table is never searched, so the full list cannot come back.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#scenario-no-options-is-not-every-option
	 */
	public function testNoOptionsIsNotEveryOption(): void {
		$schema = new Schema();
		$schema->setProperties(
			[
				'organisation' => ['type' => 'string'],
				'contact' => [
					'type' => 'string',
					'$ref' => 'contact',
					'register' => 'crm',
					'x-openregister-reference-filter' => [
						['field' => 'organisation', 'op' => 'eq', 'from' => 'organisation'],
					],
				],
			]
		);
		$this->search->expects($this->never())->method('searchObjectsPaginated');

		$response = $this->answer()->answer($this->ask('contact'), $schema);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([], $response->getData()['results']);
		$this->assertSame(0, $response->getData()['total']);
		$this->assertSame(['organisation'], $response->getData()['needs']);
	}
}

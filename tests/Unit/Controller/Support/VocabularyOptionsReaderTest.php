<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\VocabularyControllerServices;
use OCA\OpenRegister\Controller\Support\VocabularyOptionsReader;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Vocabulary\CodedOptionScope;
use OCA\OpenRegister\Service\Vocabulary\CodedOptionsBuilderInterface;
use OCA\OpenRegister\Service\Vocabulary\CodedPropertyDeclaration;
use OCA\OpenRegister\Service\Vocabulary\DeclarationLookup;
use OCA\OpenRegister\Service\Vocabulary\VocabularyDeclarationResolverInterface;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The coded-options answer a vocabulary read gives: unknown declaration, flat page, or tree.
 */
final class VocabularyOptionsReaderTest extends TestCase {
	/**
	 * The request parameters the reader sees.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	private IRequest&MockObject $request;

	private CodedOptionsBuilderInterface&MockObject $builder;

	private VocabularyDeclarationResolverInterface&MockObject $resolver;

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => array_key_exists($key, $this->params) ? $this->params[$key] : $default
		);
		$this->request->method('getHeader')->willReturn('');
		$this->builder  = $this->createMock(CodedOptionsBuilderInterface::class);
		$this->resolver = $this->createMock(VocabularyDeclarationResolverInterface::class);
	}

	private function reader(): VocabularyOptionsReader {
		return new VocabularyOptionsReader(
			request: $this->request,
			services: new VocabularyControllerServices(
				objectService: $this->createMock(ObjectOperationsInterface::class),
				options: $this->builder,
				declarationResolver: $this->resolver,
			),
		);
	}

	private function declared(string $scheme = 'https://example.org/scheme'): CodedPropertyDeclaration {
		$declaration = new CodedPropertyDeclaration(scheme: $scheme);
		$this->resolver->method('resolveDeclaration')->willReturn($declaration);
		return $declaration;
	}

	public function testAnUnknownDeclarationAnswersNull(): void {
		$this->resolver->method('resolveDeclaration')->willReturn(null);
		$this->builder->expects($this->never())->method('options');

		$this->assertNull($this->reader()->answer(new DeclarationLookup(schemaRef: 'zaak', property: 'kleur', schemeUri: '')));
	}

	public function testAFlatAnswerCarriesTheEnvelopeAndOnePage(): void {
		$this->declared();
		$this->params = ['language' => 'en'];
		$this->builder->method('options')->willReturn([
			['value' => 'r', 'label' => 'Red'],
			['value' => 'g', 'label' => 'Green'],
		]);

		$answer = $this->reader()->answer(new DeclarationLookup(schemaRef: 'zaak', property: 'kleur', schemeUri: ''));

		$this->assertSame('kleur', $answer['property']);
		$this->assertSame('https://example.org/scheme', $answer['scheme']);
		$this->assertSame('en', $answer['language']);
		$this->assertNull($answer['context']);
		$this->assertSame(2, $answer['total']);
		$this->assertSame(['r', 'g'], array_column($answer['results'], 'value'));
		$this->assertArrayNotHasKey('tree', $answer);
	}

	public function testAnEmptyPropertyIsLabelledScheme(): void {
		$this->declared();
		$this->builder->method('options')->willReturn([]);

		$answer = $this->reader()->answer(new DeclarationLookup(schemaRef: '', property: '', schemeUri: 'https://example.org/scheme'));

		$this->assertSame('scheme', $answer['property']);
	}

	public function testTheLanguageFallsBackToDutch(): void {
		$this->declared();
		$this->builder->method('options')->willReturn([]);

		$answer = $this->reader()->answer(new DeclarationLookup(schemaRef: 'zaak', property: 'kleur', schemeUri: ''));

		$this->assertSame('nl', $answer['language']);
	}

	public function testTheContextAndLanguageReachTheBuilder(): void {
		$this->declared();
		$this->params = ['context' => '  zaaktype-a ', 'language' => 'de'];
		$this->builder->expects($this->once())->method('options')
			->with($this->anything(), $this->callback(
				fn (CodedOptionScope $scope): bool => $scope->context === 'zaaktype-a' && $scope->language === 'de'
			))
			->willReturn([]);

		$answer = $this->reader()->answer(new DeclarationLookup(schemaRef: 'zaak', property: 'kleur', schemeUri: ''));

		$this->assertSame('zaaktype-a', $answer['context']);
	}

	public function testTheQueryAndLimitShapeThePage(): void {
		$this->declared();
		$this->params = ['q' => 'gr', '_limit' => '1'];
		$this->builder->method('options')->willReturn([
			['value' => 'r', 'label' => 'Red'],
			['value' => 'g', 'label' => 'Green'],
			['value' => 'y', 'label' => 'Grey'],
		]);

		$answer = $this->reader()->answer(new DeclarationLookup(schemaRef: 'zaak', property: 'kleur', schemeUri: ''));

		$this->assertSame(2, $answer['total']);
		$this->assertSame(['g'], array_column($answer['results'], 'value'));
		$this->assertSame(2, $answer['pages']);
		$this->assertTrue($answer['searchHint']);
	}

	public function testATreeRequestAnswersTheTreeAndNoPage(): void {
		$declaration = $this->declared();
		$this->params = ['tree' => 'true'];
		$this->builder->expects($this->never())->method('options');
		$this->builder->expects($this->once())->method('tree')
			->with($declaration, $this->isInstanceOf(CodedOptionScope::class))
			->willReturn([['value' => 'root', 'children' => []]]);

		$answer = $this->reader()->answer(new DeclarationLookup(schemaRef: 'zaak', property: 'kleur', schemeUri: ''));

		$this->assertSame([['value' => 'root', 'children' => []]], $answer['tree']);
		$this->assertSame('kleur', $answer['property']);
		$this->assertArrayNotHasKey('results', $answer);
	}
}

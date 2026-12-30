<?php

/**
 * Unit tests for VocabularyLabels.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Vocabulary;

use OCA\OpenRegister\Service\Vocabulary\CodedOptionsBuilderInterface;
use OCA\OpenRegister\Service\Vocabulary\CodedPropertyDeclaration;
use OCA\OpenRegister\Service\Vocabulary\DeclarationLookup;
use OCA\OpenRegister\Service\Vocabulary\VocabularyDeclarationResolverInterface;
use OCA\OpenRegister\Service\Vocabulary\VocabularyLabels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Labels by stored value from the declaration the lookup resolves, or null without one.
 */
#[CoversClass(\OCA\OpenRegister\Service\Vocabulary\VocabularyLabels::class)]
#[UsesClass(\OCA\OpenRegister\Service\Vocabulary\DeclarationLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Vocabulary\CodedPropertyDeclaration::class)]
class VocabularyLabelsTest extends TestCase {

	public function testNoDeclarationGivesNullAndListsNoOptions(): void {
		$declarations = $this->createMock(VocabularyDeclarationResolverInterface::class);
		$declarations->method('resolveDeclaration')->willReturn(null);
		$options = $this->createMock(CodedOptionsBuilderInterface::class);
		$options->expects($this->never())->method('options');

		$this->assertNull((new VocabularyLabels($declarations, $options))->labels('schema-1', 'status', ''));
	}

	public function testTheLookupCarriesTheSchemaPropertyAndScheme(): void {
		$declarations = $this->createMock(VocabularyDeclarationResolverInterface::class);
		$declarations->expects($this->once())->method('resolveDeclaration')->with(
			$this->callback(
				static fn (DeclarationLookup $lookup): bool => $lookup->schemaRef === 'schema-1'
					&& $lookup->property === 'status'
					&& $lookup->schemeUri === 'urn:scheme'
			)
		)->willReturn(null);

		(new VocabularyLabels($declarations, $this->createMock(CodedOptionsBuilderInterface::class)))->labels('schema-1', 'status', 'urn:scheme');
	}

	public function testOptionsBecomeLabelsByValueWithTheValueAsFallbackLabel(): void {
		$declaration  = new CodedPropertyDeclaration('urn:scheme');
		$declarations = $this->createMock(VocabularyDeclarationResolverInterface::class);
		$declarations->method('resolveDeclaration')->willReturn($declaration);
		$options = $this->createMock(CodedOptionsBuilderInterface::class);
		$options->expects($this->once())->method('options')->with($declaration)->willReturn(
			[
				['value' => 'open', 'label' => 'Open'],
				['value' => 'closed'],
				['label' => 'Nothing stored'],
				['value' => 7, 'label' => 'Seven'],
			]
		);

		$this->assertSame(
			['open' => 'Open', 'closed' => 'closed', '' => 'Nothing stored', '7' => 'Seven'],
			(new VocabularyLabels($declarations, $options))->labels('schema-1', 'status', '')
		);
	}

	public function testADeclarationWithoutOptionsGivesAnEmptyMapNotNull(): void {
		$declarations = $this->createMock(VocabularyDeclarationResolverInterface::class);
		$declarations->method('resolveDeclaration')->willReturn(new CodedPropertyDeclaration('urn:scheme'));
		$options = $this->createMock(CodedOptionsBuilderInterface::class);
		$options->method('options')->willReturn([]);

		$this->assertSame([], (new VocabularyLabels($declarations, $options))->labels('', '', 'urn:scheme'));
	}
}//end class

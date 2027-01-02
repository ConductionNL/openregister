<?php

/**
 * Unit tests for the card an object shows in a collaboration collection.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Collaboration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-any-object-may-be-a-collaboration-resource-req-pcr-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Collaboration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Collaboration\ObjectResourceCard;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectPreviewInterface;
use OCP\Collaboration\Reference\IReference;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Collaboration\ObjectResourceCard::class)]
final class ObjectResourceCardTest extends TestCase {

	private const REF = ['register' => 3, 'schema' => 7, 'uuid' => 'abc-123'];

	public function testTheCardIsTheFormattersCardForTheObjectsApiAddress(): void {
		$reference = $this->createMock(IReference::class);
		$reference->method('getRichObject')->willReturn(['title' => 'Permit 12', 'url' => 'https://cloud.example/x']);
		$formatter = $this->createMock(ObjectPreviewInterface::class);
		$formatter->expects($this->once())->method('buildReference')
			->with('https://cloud.example/apps/openregister/api/v1/objects/3/7/abc-123')
			->willReturn($reference);

		$card = (new ObjectResourceCard(formatter: $formatter, urls: $this->urls()))->of(ref: self::REF);

		$this->assertSame(['title' => 'Permit 12', 'url' => 'https://cloud.example/x'], $card);
	}//end testTheCardIsTheFormattersCardForTheObjectsApiAddress()

	public function testNoReferenceGivesNoCard(): void {
		$formatter = $this->createMock(ObjectPreviewInterface::class);
		$formatter->method('buildReference')->willReturn(null);

		$this->assertSame([], (new ObjectResourceCard(formatter: $formatter, urls: $this->urls()))->of(ref: self::REF));
	}//end testNoReferenceGivesNoCard()

	public function testAReferenceWithAnEmptyRichObjectGivesNoCard(): void {
		$reference = $this->createMock(IReference::class);
		$reference->method('getRichObject')->willReturn([]);
		$formatter = $this->createMock(ObjectPreviewInterface::class);
		$formatter->method('buildReference')->willReturn($reference);

		$this->assertSame([], (new ObjectResourceCard(formatter: $formatter, urls: $this->urls()))->of(ref: self::REF));
	}//end testAReferenceWithAnEmptyRichObjectGivesNoCard()

	private function urls(): IURLGenerator {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://cloud.example' . $path);

		return $urls;
	}//end urls()
}//end class

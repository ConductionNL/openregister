<?php

/**
 * Tail tests for TextDisclosureRecorder: the host it keeps for a URL without a port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-external-call-that-carries-a-documents-text-is-recorded-per-document-req-adi-005
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Files\Db\TextDisclosure;
use OCA\OpenRegister\Files\Db\TextDisclosureMapper;
use OCA\OpenRegister\Service\Anonymisation\TextDisclosureRecorder;
use OCA\OpenRegister\Service\Anonymisation\TextDisclosureSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The recorded host of a URL.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(TextDisclosureRecorder::class)]
#[UsesClass(TextDisclosureSource::class)]
#[UsesClass(TextDisclosure::class)]
final class TextDisclosureRecorderTailTest extends TestCase {

	/**
	 * A URL with a host and no port records the bare host, never the path.
	 *
	 * @return void
	 */
	public function testAUrlWithoutAPortRecordsTheBareHost(): void {
		$mapper = $this->createMock(TextDisclosureMapper::class);
		$mapper->expects($this->once())->method('insert')->willReturnArgument(0);

		$disclosure = (new TextDisclosureRecorder($mapper))->record(
			new TextDisclosureSource('file', 7),
			'Presidio',
			'https://presidio.example/analyze?x=1',
			12
		);

		$this->assertSame('presidio.example', $disclosure->getHost());
		$this->assertSame(7, $disclosure->getFileId());
	}//end testAUrlWithoutAPortRecordsTheBareHost()
}//end class

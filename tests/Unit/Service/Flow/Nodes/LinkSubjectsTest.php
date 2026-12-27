<?php

/**
 * The link step tells which object an item is, and loads the object it links to without opening it as a person.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\LookupReadInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\Nodes\LinkSubjects;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\LinkSubjects
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class LinkSubjectsTest extends TestCase {

	private function subjects(bool $lookupRuns = true): LinkSubjects {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		$lookups = $this->createMock(LookupReadInterface::class);
		$lookups->method('asLookup')->willReturnCallback(
			static fn (callable $operation): mixed => ($lookupRuns === true) ? $operation() : null
		);

		return new LinkSubjects($l10n, $lookups);
	}

	public function testTheUuidComesFromTheItemFirst(): void {
		$subject = $this->subjects()->subjectOf(['uuid' => ' u-1 ', '@self' => ['id' => 'u-2', 'register' => 'reg', 'schema' => 'sch'], 'id' => 'u-3']);

		$this->assertSame(['uuid' => 'u-1', 'register' => 'reg', 'schema' => 'sch'], $subject);
	}

	public function testTheSelfIdIsUsedBeforeTheBareId(): void {
		$this->assertSame('u-2', $this->subjects()->subjectOf(['@self' => ['id' => 'u-2'], 'id' => 'u-3'])['uuid']);
		$this->assertSame('u-3', $this->subjects()->subjectOf(['id' => 'u-3'])['uuid']);
	}

	public function testARegisterAndSchemaThatAreMissingAreEmpty(): void {
		$this->assertSame(['uuid' => 'u-1', 'register' => '', 'schema' => ''], $this->subjects()->subjectOf(['uuid' => 'u-1']));
	}

	public function testAnItemWithoutAnIdentityIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('could not tell which object the item is');
		$this->subjects()->subjectOf(['uuid' => '  ', 'title' => 'x']);
	}

	public function testTheSourceIsLoadedByUuidThroughALookup(): void {
		$source = new ObjectEntity();
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('find')->willReturn($source);

		$this->assertSame($source, $this->subjects()->sourceOf(['uuid' => 'u-1'], $objects));
	}

	public function testASourceThatNoLongerExistsIsRefused(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('no longer exists');
		$this->subjects()->sourceOf(['uuid' => 'u-1'], $objects);
	}

	public function testALookupThatAnswersNothingIsTheSameAsMissing(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('find');

		$this->expectException(RuntimeException::class);
		$this->subjects(lookupRuns: false)->sourceOf(['uuid' => 'u-1'], $objects);
	}
}

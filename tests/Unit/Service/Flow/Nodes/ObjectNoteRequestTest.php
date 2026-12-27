<?php

/**
 * ObjectNoteRequest: the note one item asks an object-note step for.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteRequest;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */
class ObjectNoteRequestTest extends TestCase {

	private function request(array $config): ObjectNoteRequest {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new ObjectNoteRequest($config, $l10n);
	}

	public function testTheNoteCarriesTheObjectTextSourceTimeAndAuthorOfTheItem(): void {
		$note = $this->request([
			'message' => '{{ body }}', 'sourceSystem' => 'jira', 'externalId' => '{{ id }}', 'sourceUrl' => 'https://x/{{ id }}',
			'createdAt' => '{{ at }}', 'authorName' => '{{ who }}', 'visibility' => 'internal', 'metadata' => ['k' => '{{ k }}', 'gone' => '{{ none }}'],
		])->noteOf(['uuid' => 'obj-1', 'body' => 'Hello', 'id' => 'C-9', 'at' => '2026-01-02T03:04:05+00:00', 'who' => 'Sam', 'k' => 'v'], '0');

		$this->assertSame('obj-1', $note['uuid']);
		$this->assertSame('Hello', $note['message']);
		$this->assertSame('C-9', $note['externalId']);
		$this->assertSame('jira', $note['source']->toArray()['system']);
		$this->assertFalse($note['deleted']);
		$this->assertEquals(new DateTimeImmutable('2026-01-02T03:04:05+00:00'), $note['createdAt']);
		$this->assertSame('Sam', $note['authorName']);
		$this->assertSame('internal', $note['visibility']);
		$this->assertSame([], $note['audienceGroups']);
	}

	public function testTheObjectComesFromTheStepConfigurationBeforeTheItem(): void {
		$note = $this->request(['uuid' => '{{ target }}', 'message' => 'Hi'])->noteOf(['uuid' => 'own', 'target' => 'chosen'], '0');
		$this->assertSame('chosen', $note['uuid']);
	}

	public function testAnItemWithoutAnObjectIsRefusedWithItsPosition(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Item 7 names no object for the note');
		$this->request(['message' => 'Hi'])->noteOf([], '7');
	}

	public function testAnEmptyTextIsRefusedForACommentTheSourceStillHas(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The note text is empty for object obj-1.');
		$this->request(['message' => '{{ body }}'])->noteOf(['uuid' => 'obj-1'], '0');
	}

	public function testACommentTheSourceDeletedMayComeWithoutText(): void {
		$note = $this->request(['message' => '{{ body }}', 'deleted' => '{{ gone }}'])->noteOf(['uuid' => 'obj-1', 'gone' => 'Yes'], '0');
		$this->assertTrue($note['deleted']);
		$this->assertSame('', $note['message']);
	}

	public function testWithoutSourceSystemOrIdThereIsNoSourceLink(): void {
		$note = $this->request(['message' => 'Hi'])->noteOf(['uuid' => 'obj-1'], '0');
		$this->assertNull($note['source']);
		$this->assertNull($note['externalId']);
		$this->assertNull($note['createdAt']);
		$this->assertNull($note['authorName']);
		$this->assertNull($note['visibility']);
	}

	public function testTheVisibilityMapPicksTheEntryOfTheItemsSourceVisibility(): void {
		$config = [
			'message' => 'Hi', 'visibility' => 'internal', 'sourceVisibility' => '{{ vis }}',
			'visibilityMap' => ['open' => 'public', 'team' => ['visibility' => 'internal', 'audienceGroups' => ['staff', 3, 'ops']]],
		];
		$request = $this->request($config);

		$this->assertSame(['public', []], $this->visibility($request->noteOf(['uuid' => 'o', 'vis' => 'open'], '0')));
		$this->assertSame(['internal', ['staff', 'ops']], $this->visibility($request->noteOf(['uuid' => 'o', 'vis' => 'team'], '0')));
		$this->assertSame(['internal', []], $this->visibility($request->noteOf(['uuid' => 'o', 'vis' => 'other'], '0')));
	}

	public function testATimeThatDoesNotParseIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The note time "not a date" is not a date.');
		$this->request(['message' => 'Hi', 'createdAt' => 'not a date'])->noteOf(['uuid' => 'o'], '0');
	}

	/**
	 * @return array{0: ?string, 1: array}
	 */
	private function visibility(array $note): array {
		return [$note['visibility'], $note['audienceGroups']];
	}
}

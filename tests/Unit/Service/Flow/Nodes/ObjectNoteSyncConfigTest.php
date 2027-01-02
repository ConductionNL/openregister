<?php

/**
 * ObjectNoteSyncConfig: which sync settings an object-note step refuses and how it reads the adoption mode.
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

use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteSyncConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */
class ObjectNoteSyncConfigTest extends TestCase {

	private function config(): ObjectNoteSyncConfig {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new ObjectNoteSyncConfig($l10n);
	}

	public function testAnEmptyConfigurationIsAccepted(): void {
		$this->config()->validate([]);
		$this->addToAssertionCount(1);
	}

	public function testASyncingStepThatDedupesBySourceIdIsAccepted(): void {
		$this->config()->validate(['sync' => true, 'adopt' => 'only', 'dedupe' => 'externalId', 'visibility' => 'public', 'unknownAuthor' => 'external', 'visibilityMap' => ['a' => 'internal', 'b' => ['visibility' => 'public', 'audienceGroups' => ['x']]], 'metadata' => ['k' => '{{ v }}']]);
		$this->addToAssertionCount(1);
	}

	/**
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function refusals(): array {
		return [
			'visibility' => [['visibility' => 'secret'], '"visibility" is one of: internal, public.'],
			'unknownAuthor' => [['unknownAuthor' => 'guess'], '"unknownAuthor" is one of: refuse, external.'],
			'map entry' => [['visibilityMap' => ['a' => 'secret']], 'Each "visibilityMap" entry is one of: internal, public.'],
			'map entry object' => [['visibilityMap' => ['a' => ['visibility' => 'secret']]], 'Each "visibilityMap" entry is one of: internal, public.'],
			'adopt mode' => [['adopt' => 'maybe'], '"adopt" is true, false or "only".'],
			'adopt without dedupe' => [['adopt' => true], 'A note step that adopts existing notes skips by source id: set "dedupe" to "externalId" or "noteId".'],
			'sync not bool' => [['sync' => 'yes'], '"sync" is true or false.'],
			'sync without dedupe' => [['sync' => true], 'A note step that syncs notes skips by source id: set "dedupe" to "externalId" or "noteId".'],
			'metadata not map' => [['metadata' => 'x'], '"metadata" is a map of names to templates.'],
		];
	}

	#[DataProvider('refusals')]
	public function testASettingTheRunCannotActOnIsRefusedWithItsReason(array $config, string $reason): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage($reason);
		$this->config()->validate($config);
	}

	/**
	 * @return array<string, array{0: mixed, 1: bool|string|null}>
	 */
	public static function adoptModes(): array {
		return [
			'true' => [true, true], '1' => ['1', true], 'true text' => ['true', true],
			'only' => ['only', 'only'],
			'false' => [false, false], 'empty' => ['', false], '0' => ['0', false], 'false text' => ['false', false], 'null' => [null, false],
			'unknown' => ['maybe', null], 'number' => [2, null],
		];
	}

	#[DataProvider('adoptModes')]
	public function testTheAdoptModeIsReadFromTheLooseValue(mixed $adopt, bool|string|null $expected): void {
		$this->assertSame($expected, $this->config()->adoptMode(['adopt' => $adopt]));
	}

	public function testAbsentAdoptMeansNoAdoption(): void {
		$this->assertFalse($this->config()->adoptMode([]));
	}
}

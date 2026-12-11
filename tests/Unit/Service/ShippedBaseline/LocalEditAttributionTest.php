<?php

/**
 * Who changed a diverged part of an app-shipped schema, and when, read from the schema's edits on the trail.
 *
 * The edit history contract is the seam; the edits are shaped as
 * SchemaEditHistory hands out what EntityEditAuditor wrote (local-changes-to-app-shipped-configuration task 2.2).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/local-changes-to-app-shipped-configuration/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

use OCA\OpenRegister\Kernel\Contracts\SchemaEditHistoryInterface;
use OCA\OpenRegister\Service\ShippedBaseline\LocalEditAttribution;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The attribution of local changes.
 *
 * @covers \OCA\OpenRegister\Service\ShippedBaseline\LocalEditAttribution
 */
final class LocalEditAttributionTest extends TestCase {

	/**
	 * One edit as the history hands it out.
	 *
	 * @param string             $user  The actor's uid.
	 * @param string             $at    The moment.
	 * @param array<int, string> $paths The paths the edit touched.
	 *
	 * @return array<string, mixed> The edit.
	 */
	private static function edit(string $user, string $at, array $paths): array {
		return ['user' => $user, 'userName' => ucfirst($user), 'at' => $at, 'cause' => 'person', 'paths' => $paths];
	}//end edit()

	/**
	 * The attribution over a history that answers with the given edits, newest first.
	 *
	 * @param array<int, array<string, mixed>> $edits    The edits.
	 * @param array<int, int>|null             $captured Set to the schema id and limit the history was asked.
	 *
	 * @return LocalEditAttribution The attribution.
	 */
	private function attribution(array $edits, ?array &$captured=null): LocalEditAttribution {
		$history = $this->createMock(SchemaEditHistoryInterface::class);
		$history->method('recentEdits')->willReturnCallback(
			static function (int $schemaId, int $limit) use ($edits, &$captured): array {
				$captured = [$schemaId, $limit];
				return $edits;
			}
		);

		return new LocalEditAttribution(history: $history, logger: new NullLogger());
	}//end attribution()

	/**
	 * Two locally edited properties each name who changed them and when.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/local-changes-to-app-shipped-configuration/specs/schema-import/spec.md#scenario-an-administrator-sees-the-local-configuration-in-one-place
	 */
	public function testEachLocalChangeNamesItsActorAndMoment(): void {
		$rows = [
			self::edit(user: 'noor', at: '2026-12-02T09:30:00+00:00', paths: ['properties.email.format']),
			self::edit(user: 'bram', at: '2026-11-20T14:00:00+00:00', paths: ['properties.level.title', 'properties.level.maxLength']),
		];
		$query = null;

		$attributed = $this->attribution(edits: $rows, captured: $query)->attribute(
			schemaId: 329,
			divergences: [
				['path' => 'properties.email.format', 'state' => 'local', 'shipped' => 'email', 'live' => 'idn-email'],
				['path' => 'properties.level.title', 'state' => 'local', 'shipped' => 'Level', 'live' => 'Niveau'],
			]
		);

		$this->assertSame(
			['noor', 'Noor', 'person', '2026-12-02T09:30:00+00:00'],
			[$attributed[0]['changedBy'], $attributed[0]['changedByName'], $attributed[0]['changedCause'], $attributed[0]['changedAt']]
		);
		$this->assertSame(['bram', '2026-11-20T14:00:00+00:00'], [$attributed[1]['changedBy'], $attributed[1]['changedAt']]);
		$this->assertSame('idn-email', $attributed[0]['live'], 'the report entry itself is kept');
		$this->assertSame([329, LocalEditAttribution::MAX_EDITS], $query);
	}//end testEachLocalChangeNamesItsActorAndMoment()

	/**
	 * The newest edit of a path wins over an older one.
	 *
	 * @return void
	 */
	public function testTheLastEditOfAPathIsNamed(): void {
		$rows = [
			self::edit(user: 'noor', at: '2026-12-02T09:30:00+00:00', paths: ['properties.level.title']),
			self::edit(user: 'bram', at: '2026-11-20T14:00:00+00:00', paths: ['properties.level.title']),
		];

		$attributed = $this->attribution(edits: $rows)->attribute(schemaId: 329, divergences: [['path' => 'properties.level.title']]);

		$this->assertSame('noor', $attributed[0]['changedBy']);
	}//end testTheLastEditOfAPathIsNamed()

	/**
	 * An edit recorded on the part that holds the path, or inside it, explains the path.
	 *
	 * @return void
	 */
	public function testAnEditOfTheHoldingPartOrInsideItCounts(): void {
		$rows = [
			self::edit(user: 'noor', at: '2026-12-02T09:30:00+00:00', paths: ['properties.address']),
			self::edit(user: 'bram', at: '2026-11-20T14:00:00+00:00', paths: ['authorization.read']),
		];

		$attributed = $this->attribution(edits: $rows)->attribute(
			schemaId: 329,
			divergences: [['path' => 'properties.address.items.type'], ['path' => 'authorization']]
		);

		$this->assertSame('noor', $attributed[0]['changedBy']);
		$this->assertSame('bram', $attributed[1]['changedBy']);
	}//end testAnEditOfTheHoldingPartOrInsideItCounts()

	/**
	 * A path that only shares a prefix of its name is not the same part.
	 *
	 * @return void
	 */
	public function testANameThatOnlySharesAPrefixIsNotTheSamePart(): void {
		$rows = [self::edit(user: 'noor', at: '2026-12-02T09:30:00+00:00', paths: ['properties.level'])];

		$attributed = $this->attribution(edits: $rows)->attribute(schemaId: 329, divergences: [['path' => 'properties.levelCode.title']]);

		$this->assertArrayNotHasKey('changedBy', $attributed[0]);
	}//end testANameThatOnlySharesAPrefixIsNotTheSamePart()

	/**
	 * A change the trail does not explain carries no actor at all, not a null that reads as nobody.
	 *
	 * @return void
	 */
	public function testAnUnexplainedChangeCarriesNoActor(): void {
		$attributed = $this->attribution(edits: [])->attribute(schemaId: 329, divergences: [['path' => 'required', 'state' => 'local']]);

		$this->assertSame([['path' => 'required', 'state' => 'local']], $attributed);
	}//end testAnUnexplainedChangeCarriesNoActor()

	/**
	 * An unreadable history leaves the report as it was.
	 *
	 * @return void
	 */
	public function testAnUnreadableTrailLeavesTheReport(): void {
		$history = $this->createMock(SchemaEditHistoryInterface::class);
		$history->method('recentEdits')->willThrowException(new RuntimeException('database gone'));

		$attributed = (new LocalEditAttribution(history: $history, logger: new NullLogger()))->attribute(
			schemaId: 329,
			divergences: [['path' => 'required']]
		);

		$this->assertSame([['path' => 'required']], $attributed);
	}//end testAnUnreadableTrailLeavesTheReport()

	/**
	 * Nothing diverged: the history is not read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/local-changes-to-app-shipped-configuration/specs/schema-import/spec.md#scenario-an-untouched-instance-reports-nothing
	 */
	public function testNothingDivergedReadsNoTrail(): void {
		$history = $this->createMock(SchemaEditHistoryInterface::class);
		$history->expects($this->never())->method('recentEdits');

		$this->assertSame([], (new LocalEditAttribution(history: $history, logger: new NullLogger()))->attribute(schemaId: 329, divergences: []));
	}//end testNothingDivergedReadsNoTrail()
}//end class

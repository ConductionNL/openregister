<?php

/**
 * Unit tests for ObjectActionElevator: the body runs inside the action's resolved elevation,
 * attributed to the person, and the elevation closes when the body returns or throws.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Service\ObjectAction\ElevatedWrite;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationEntries;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ObjectActionElevatorTest extends TestCase {

	/**
	 * An elevator whose resolver turns the declared entries into one resolved entry.
	 *
	 * @param string|null $uid The signed-in person, or null for nobody.
	 *
	 * @return ObjectActionElevator The elevator.
	 */
	private function elevator(?string $uid): ObjectActionElevator {
		$declared = [['register' => 'zaken', 'schema' => 'zaak', 'verbs' => ['update']]];
		$entries  = $this->createMock(ObjectActionElevationEntries::class);
		$entries->expects($this->once())
			->method('resolve')
			->with($declared)
			->willReturn([['register' => '3', 'schema' => '9', 'verbs' => ['update']]]);

		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new ObjectActionElevator($entries, $session);
	}

	/**
	 * The action that declares the elevation.
	 *
	 * @return ObjectActionDefinition The definition.
	 */
	private function definition(): ObjectActionDefinition {
		return ObjectActionDefinition::fromDeclaration('close', [
			'steps' => [],
			'elevate' => [['register' => 'zaken', 'schema' => 'zaak', 'verbs' => ['update']]],
		]);
	}

	public function testTheBodyRunsWithTheResolvedEntriesAndThePersonAndItsResultIsReturned(): void {
		$inside = $this->elevator('ines')->run(
			$this->definition(),
			static function (): array {
				return [
					ObjectActionElevationScope::permits(new ElevatedWrite(9, 3, 'update')),
					ObjectActionElevationScope::permits(new ElevatedWrite(9, 3, 'delete')),
					ObjectActionElevationScope::attributionFor(3, 9, 'update'),
				];
			}
		);

		$this->assertSame([true, false, ['elevatedBy' => 'close', 'triggeredBy' => 'ines', 'runAs' => 'system']], $inside);
		$this->assertFalse(ObjectActionElevationScope::permits(new ElevatedWrite(9, 3, 'update')), 'the elevation ends with the run');
	}

	public function testWithNobodySignedInTheWriteIsAttributedToNoPerson(): void {
		$attribution = $this->elevator(null)->run(
			$this->definition(),
			static function (): ?array {
				ObjectActionElevationScope::permits(new ElevatedWrite(9, 3, 'update'));

				return ObjectActionElevationScope::attributionFor(3, 9, 'update');
			}
		);

		$this->assertSame(['elevatedBy' => 'close', 'triggeredBy' => null, 'runAs' => 'system'], $attribution);
	}

	public function testTheElevationClosesWhenTheBodyThrows(): void {
		try {
			$this->elevator('ines')->run(
				$this->definition(),
				static function (): never {
					throw new RuntimeException('body failed');
				}
			);
			$this->fail('the body\'s exception is passed on');
		} catch (RuntimeException $exception) {
			$this->assertSame('body failed', $exception->getMessage());
		}

		$this->assertFalse(ObjectActionElevationScope::permits(new ElevatedWrite(9, 3, 'update')));
	}
}

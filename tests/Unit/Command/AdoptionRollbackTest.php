<?php

/**
 * The rollback of an organisation adoption removes only what the adoption made and nobody used since.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/virtual-schema-semantic-providers/tasks.md#5-follow-ons-out-of-this-change-one-pr-each
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\AdoptLeafOrganisationsCommand;
use OCA\OpenRegister\Command\AdoptionRollback;
use OCA\OpenRegister\Command\LeafOrganisationStores;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(\OCA\OpenRegister\Command\AdoptionRollback::class)]
#[CoversClass(\OCA\OpenRegister\Command\AdoptLeafOrganisationsCommand::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Contract\RegisterSchemaSlugs::class)]
#[UsesClass(\OCA\OpenRegister\Command\LeafOrganisationStores::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Command\AdoptionRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Command\Support\CommandOptions::class)]
class AdoptionRollbackTest extends TestCase {

	private const A = '11111111-1111-4111-8111-111111111111';
	private const B = '22222222-2222-4222-8222-222222222222';
	private const C = '33333333-3333-4333-8333-333333333333';
	private const D = '44444444-4444-4444-8444-444444444444';
	private const OUTSIDE = '55555555-5555-4555-8555-555555555555';

	/**
	 * Deleted uuids.
	 *
	 * @var list<string>
	 */
	private array $deleted = [];

	/**
	 * An organisation row.
	 *
	 * @param string      $uuid       The uuid.
	 * @param string      $slug       The slug.
	 * @param array       $users      The members.
	 * @param string|null $mergedInto The uuid it is merged into.
	 *
	 * @return Organisation
	 */
	private static function organisation(string $uuid, string $slug, array $users=[], ?string $mergedInto=null): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		$organisation->setSlug($slug);
		$organisation->setUsers($users);
		if ($mergedInto !== null) {
			$organisation->setMergedInto($mergedInto);
		}

		return $organisation;
	}//end organisation()

	/**
	 * Run the command with --rollback over four leaf rows A-D.
	 *
	 * @param bool        $apply    Whether to write.
	 * @param string|null $failUuid A uuid whose delete throws.
	 *
	 * @return array{0: int, 1: string}
	 */
	private function rollback(bool $apply, ?string $failUuid=null): array {
		$this->deleted = [];
		$rows = array_map(static fn (string $uuid): array => ['@self' => ['uuid' => $uuid], 'name' => 'Leaf'], [self::A, self::B, self::C, self::D]);
		$reader = $this->createMock(ObjectService::class);
		$reader->method('searchObjectsBySlug')->willReturn($rows);

		$adoptedA = self::organisation(uuid: self::A, slug: 'adopted-' . self::A);
		$joinedB  = self::organisation(uuid: self::B, slug: 'adopted-' . self::B, users: ['pieter']);
		$ownC     = self::organisation(uuid: self::C, slug: 'gemeente-zuiddrecht');
		$targetD  = self::organisation(uuid: self::D, slug: 'adopted-' . self::D);
		$outside  = self::organisation(uuid: self::OUTSIDE, slug: 'adopted-' . self::OUTSIDE, mergedInto: self::D);

		$mapper = $this->createMock(OrganisationMapper::class);
		$mapper->method('findMultipleByUuid')->willReturn([$adoptedA, $joinedB, $ownC, $targetD]);
		$mapper->method('findAll')->willReturn([$adoptedA, $joinedB, $ownC, $targetD, $outside]);
		$mapper->method('insert')->willThrowException(new RuntimeException('a rollback never inserts'));
		$mapper->method('delete')->willReturnCallback(function (Organisation $organisation) use ($failUuid): Organisation {
			if ($organisation->getUuid() === $failUuid) {
				throw new RuntimeException('locked');
			}

			$this->deleted[] = (string) $organisation->getUuid();
			return $organisation;
		});

		$tester = new CommandTester(
			new AdoptLeafOrganisationsCommand(stores: new LeafOrganisationStores(organisationMapper: $mapper, objectService: $reader), logger: $this->createMock(LoggerInterface::class))
		);
		$input = ['--register' => 'publication', '--rollback' => true];
		if ($apply === true) {
			$input['--apply'] = true;
		}

		$code = $tester->execute($input);
		return [$code, $tester->getDisplay()];
	}//end rollback()

	/**
	 * A dry run reports and removes nothing.
	 *
	 * @return void
	 */
	public function testADryRunRemovesNothing(): void {
		[$code, $display] = $this->rollback(apply: false);

		$this->assertSame(Command::SUCCESS, $code);
		$this->assertSame([], $this->deleted);
		$this->assertStringContainsString('WOULD REMOVE ' . self::A, $display);
		$this->assertStringContainsString('Removed=1, kept=3, failed=0 (dry run', $display);
	}//end testADryRunRemovesNothing()

	/**
	 * Called directly, preview() reports the same tally as run() would, and deletes nothing.
	 *
	 * @return void
	 */
	public function testPreviewDeletesNothingAndRunDeletesTheSameOnes(): void {
		$adopted = self::organisation(uuid: self::A, slug: 'adopted-' . self::A);
		$joined  = self::organisation(uuid: self::B, slug: 'adopted-' . self::B, users: ['alice']);
		$deleted = [];
		$mapper  = $this->createMock(OrganisationMapper::class);
		$mapper->method('findMultipleByUuid')->willReturn([$adopted, $joined]);
		$mapper->method('findAll')->willReturn([$adopted, $joined]);
		$mapper->method('delete')->willReturnCallback(function (Organisation $organisation) use (&$deleted): Organisation {
			$deleted[] = (string) $organisation->getUuid();
			return $organisation;
		});
		$rollback = new AdoptionRollback(organisationMapper: $mapper);

		$preview = $rollback->preview(uuids: [self::A, self::B], output: new BufferedOutput());
		$this->assertSame(['removed' => 1, 'kept' => 1, 'failed' => 0], $preview);
		$this->assertSame([], $deleted);

		$this->assertSame($preview, $rollback->run(uuids: [self::A, self::B], output: new BufferedOutput()));
		$this->assertSame([self::A], $deleted);
	}//end testPreviewDeletesNothingAndRunDeletesTheSameOnes()

	/**
	 * Applied, only the untouched adopted copy goes; joined, foreign and merged-into rows stay.
	 *
	 * @return void
	 */
	public function testOnlyAnUntouchedAdoptedCopyIsRemoved(): void {
		[$code, $display] = $this->rollback(apply: true);

		$this->assertSame(Command::SUCCESS, $code);
		$this->assertSame([self::A], $this->deleted);
		$this->assertStringContainsString('KEEP ' . self::B . ': it has members since the adoption', $display);
		$this->assertStringContainsString('KEEP ' . self::C . ': not created by the adoption', $display);
		$this->assertStringContainsString('KEEP ' . self::D . ': another organisation was merged into it', $display);
	}//end testOnlyAnUntouchedAdoptedCopyIsRemoved()

	/**
	 * A delete that fails is counted and fails the command.
	 *
	 * @return void
	 */
	public function testAFailedRemovalFailsTheCommand(): void {
		[$code, $display] = $this->rollback(apply: true, failUuid: self::A);

		$this->assertSame(Command::FAILURE, $code);
		$this->assertStringContainsString('FAILED ' . self::A . ': locked', $display);
	}//end testAFailedRemovalFailsTheCommand()

	/**
	 * The keep rule on its own.
	 *
	 * @return void
	 */
	public function testKeepReason(): void {
		$this->assertNull(AdoptionRollback::keepReason(organisation: self::organisation(uuid: self::A, slug: 'adopted-' . self::A), mergedFromOutside: false));
		$this->assertSame(
			'another organisation was merged into it',
			AdoptionRollback::keepReason(organisation: self::organisation(uuid: self::A, slug: 'adopted-' . self::A), mergedFromOutside: true)
		);
	}//end testKeepReason()
}//end class

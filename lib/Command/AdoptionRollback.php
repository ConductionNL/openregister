<?php

/**
 * AdoptionRollback — undoes an organisation adoption for one leaf schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Removes the Organisations an adoption created for a leaf schema's rows, and nothing else.
 *
 * The leaf rows are never touched by the adoption, so removing the adopted copy restores the
 * state before it. An Organisation is removed only when the adoption made it (its slug is
 * `adopted-<uuid>`), nobody became a member of it since, and no organisation outside this
 * rollback was merged into it. Anything else is kept and reported, so a rollback never
 * takes away data that was added after the adoption.
 *
 * @spec openspec/changes/virtual-schema-semantic-providers/tasks.md#5-follow-ons-out-of-this-change-one-pr-each
 */
final class AdoptionRollback {

	/**
	 * Constructor.
	 *
	 * @param OrganisationMapperInterface $organisationMapper The organisations.
	 */
	public function __construct(
		private readonly OrganisationMapperInterface $organisationMapper,
	) {
	}//end __construct()

	/**
	 * Roll back the adoption of these leaf rows.
	 *
	 * @param list<string>    $uuids  The uuids of the leaf rows (an adopted Organisation carries the same uuid).
	 * @param OutputInterface $output Where each decision is reported.
	 *
	 * @return array{removed: int, kept: int, failed: int} What happened.
	 *
	 * @spec openspec/changes/virtual-schema-semantic-providers/tasks.md#5-follow-ons-out-of-this-change-one-pr-each
	 */
	public function run(array $uuids, OutputInterface $output): array {
		return self::report(
			decisions: $this->walk(uuids: $uuids, act: fn (Organisation $organisation): array => $this->remove(organisation: $organisation)),
			output: $output
		);
	}//end run()

	/**
	 * Report what a rollback of these leaf rows would do, and remove nothing.
	 *
	 * @param list<string>    $uuids  The uuids of the leaf rows (an adopted Organisation carries the same uuid).
	 * @param OutputInterface $output Where each decision is reported.
	 *
	 * @return array{removed: int, kept: int, failed: int} What would happen.
	 *
	 * @spec openspec/changes/virtual-schema-semantic-providers/tasks.md#5-follow-ons-out-of-this-change-one-pr-each
	 */
	public function preview(array $uuids, OutputInterface $output): array {
		return self::report(
			decisions: $this->walk(
				uuids: $uuids,
				act: static fn (Organisation $organisation): array => ['removed', sprintf('  <comment>WOULD REMOVE %s</comment>', $organisation->getUuid())]
			),
			output: $output
		);
	}//end preview()

	/**
	 * Decide per adopted Organisation whether it stays, and hand each one that goes to $act.
	 *
	 * @param list<string>                                       $uuids The uuids of the leaf rows.
	 * @param callable(Organisation): array{0: string, 1: string} $act   What to do with one that goes: its tally kind and report line.
	 *
	 * @return list<array{0: string, 1: string}> Per Organisation, in order, its tally kind and report line.
	 */
	private function walk(array $uuids, callable $act): array {
		$decisions = [];
		$merged    = $this->mergedFromOutside(inSet: array_fill_keys($uuids, true));
		foreach ($this->organisationMapper->findMultipleByUuid($uuids) as $organisation) {
			$reason      = self::keepReason(organisation: $organisation, mergedFromOutside: isset($merged[(string) $organisation->getUuid()]));
			$decisions[] = match (true) {
				$reason !== null => ['kept', sprintf('  <comment>KEEP %s: %s</comment>', $organisation->getUuid(), $reason)],
				default => $act($organisation),
			};
		}

		return $decisions;
	}//end walk()

	/**
	 * Write each decision's report line and count the decisions per kind.
	 *
	 * @param list<array{0: string, 1: string}> $decisions The tally kind and report line per Organisation.
	 * @param OutputInterface                    $output    Where each decision is reported.
	 *
	 * @return array{removed: int, kept: int, failed: int} The tally.
	 */
	private static function report(array $decisions, OutputInterface $output): array {
		$tally = ['removed' => 0, 'kept' => 0, 'failed' => 0];
		foreach ($decisions as [$kind, $line]) {
			$output->writeln($line);
			$tally[$kind]++;
		}

		return $tally;
	}//end report()

	/**
	 * Remove one adopted Organisation; a failed delete is reported, not thrown.
	 *
	 * @param Organisation $organisation The Organisation the rollback may remove.
	 *
	 * @return array{0: 'removed'|'failed', 1: string} The tally to count and the line to report.
	 */
	private function remove(Organisation $organisation): array {
		$uuid = (string) $organisation->getUuid();
		try {
			$this->organisationMapper->delete($organisation);
		} catch (Throwable $e) {
			return ['failed', sprintf('  <error>FAILED %s: %s</error>', $uuid, $e->getMessage())];
		}

		return ['removed', sprintf('  <info>REMOVED %s</info>', $uuid)];
	}//end remove()

	/**
	 * Why an Organisation stays, or null when the rollback may remove it.
	 *
	 * @param Organisation $organisation      The Organisation carrying a leaf row's uuid.
	 * @param bool         $mergedFromOutside Whether an organisation outside the rollback merges into it.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/virtual-schema-semantic-providers/tasks.md#5-follow-ons-out-of-this-change-one-pr-each
	 */
	public static function keepReason(Organisation $organisation, bool $mergedFromOutside): ?string {
		$uuid = (string) $organisation->getUuid();
		if ((string) $organisation->getSlug() !== 'adopted-' . substr($uuid, 0, 36)) {
			return 'not created by the adoption';
		}

		if (empty($organisation->getUsers()) === false) {
			return 'it has members since the adoption';
		}

		if ($mergedFromOutside === true) {
			return 'another organisation was merged into it';
		}

		return null;
	}//end keepReason()

	/**
	 * The uuids that an organisation outside the rollback set is merged into.
	 *
	 * @param array<string, bool> $inSet The rollback set, as keys.
	 *
	 * @return array<string, bool>
	 */
	private function mergedFromOutside(array $inSet): array {
		$targets = [];
		foreach ($this->organisationMapper->findAll(limit: 10000, offset: 0, filters: []) as $organisation) {
			$target = (string) ($organisation->getMergedInto() ?? '');
			if ($target !== '' && isset($inSet[(string) $organisation->getUuid()]) === false) {
				$targets[$target] = true;
			}
		}

		return $targets;
	}//end mergedFromOutside()
}//end class

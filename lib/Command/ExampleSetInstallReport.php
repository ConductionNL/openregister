<?php

/**
 * OpenRegister example set install report
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints what an example-set install wrote, kept, refused and could not find,
 * and the passwords of the accounts it created. Split out of ExampleSetInstallCommand.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-install-proves-what-arrived-req-exs-006
 */
final class ExampleSetInstallReport {
	/**
	 * The report's parts, in print order, with the word each line starts with.
	 */
	private const REPORT_PARTS = [
		'registers'   => 'Register',
		'groups'      => 'Group',
		'users'       => 'Account',
		'memberships' => 'Membership',
		'changes'     => 'Change',
		'appConfig'   => 'App config',
		'userPreferences' => 'User preference',
		'tasks'       => 'Task',
		'views'       => 'View',
		'watchers'    => 'Watcher',
		'parties'     => 'Party',
		'notes'       => 'Note',
		'readStates'  => 'Read state',
		'flows'       => 'Flow',
	];

	/**
	 * Hold the command output.
	 *
	 * @param OutputInterface $output The command output.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-install-proves-what-arrived-req-exs-006
	 */
	public function __construct(
		private readonly OutputInterface $output,
	) {
	}//end __construct()

	/**
	 * Print what the install did, what went wrong and the new passwords.
	 *
	 * @param array<string, mixed> $report The installer's report.
	 *
	 * @return void
	 */
	public function print(array $report): void {
		$this->parts(report: $report);
		$this->types(types: $report['types']);

		if ($report['files'] > 0) {
			$this->output->writeln('Files attached: '.$report['files']);
		}

		$this->outstanding(report: $report);
		$this->passwords(passwords: $report['passwords']);
	}//end print()

	/**
	 * Print the outcome of every register, group, account and other part the set wrote, part by part.
	 *
	 * @param array<string, mixed> $report The installer's report.
	 *
	 * @return void
	 */
	private function parts(array $report): void {
		foreach (self::REPORT_PARTS as $part => $word) {
			foreach (($report[$part] ?? []) as $name => $outcome) {
				$this->output->writeln($word.' '.$name.': '.$this->word(outcome: $outcome));
			}
		}
	}//end parts()

	/**
	 * Print the passwords of the accounts this install made, once.
	 *
	 * @param array<string, string> $passwords The new passwords by uid.
	 *
	 * @return void
	 */
	private function passwords(array $passwords): void {
		if ($passwords === []) {
			return;
		}

		$this->output->writeln('New passwords, shown once and stored nowhere:');
		foreach ($passwords as $uid => $password) {
			$this->output->writeln('  '.$uid.': '.$password);
		}
	}//end passwords()

	/**
	 * Print the counts per register and schema.
	 *
	 * @param array<string, array<string, int>> $types  Counts by `<register> <schema>`.
	 *
	 * @return void
	 */
	private function types(array $types): void {
		foreach ($types as $type => $counts) {
			$this->output->writeln(
				sprintf(
					'%s: %d declared, %d created, %d already there%s, %d found afterwards',
					$type,
					$counts['declared'],
					$counts['created'],
					$counts['kept'],
					$this->refreshedNote(counts: $counts),
					$counts['arrived']
				)
			);
		}
	}//end types()

	/**
	 * " (n refreshed, m unchanged)" after a `--refresh`, nothing otherwise.
	 *
	 * @param array<string, int> $counts The counts of one type.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-refresh-rewrites-every-object-the-set-declares
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-refresh-writes-only-an-object-whose-values-differ
	 */
	private function refreshedNote(array $counts): string {
		if (isset($counts['refreshed']) === false && isset($counts['unchanged']) === false) {
			return '';
		}

		return sprintf(' (%d refreshed, %d unchanged)', ($counts['refreshed'] ?? 0), ($counts['unchanged'] ?? 0));
	}//end refreshedNote()

	/**
	 * Print what was left as it is, and what is not written, not there or not kept.
	 *
	 * @param array<string, mixed> $report The installer's report.
	 *
	 * @return void
	 */
	private function outstanding(array $report): void {
		foreach ($report['left'] as $line) {
			$this->output->writeln('Left as it is: '.$line);
		}

		foreach (($report['skipped'] ?? []) as $line) {
			$this->output->writeln('<comment>Skipped (optional): '.$line.'</comment>');
		}

		$this->problems(report: $report);
		$this->refusedFiles(refused: ($report['refusedFiles'] ?? []));
	}//end outstanding()

	/**
	 * Print what is not written, refused, not on the instance or not kept, one error line each.
	 *
	 * @param array<string, mixed> $report The installer's report.
	 *
	 * @return void
	 */
	private function problems(array $report): void {
		$problems = [
			'Not written: '          => $report['dropped'],
			'File refused: '         => ($report['refusedFiles'] ?? []),
			'Not on the instance: '  => $report['missing'],
			'Written but not kept: ' => $report['lost'],
		];
		foreach ($problems as $words => $lines) {
			foreach ($lines as $line) {
				$this->output->writeln('<error>'.$words.$line.'</error>');
			}
		}
	}//end problems()

	/**
	 * Print how many of the set's files the instance refused, when any was.
	 *
	 * @param array<int, string> $refused One line per refused file, each naming the file and why.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
	 */
	private function refusedFiles(array $refused): void {
		if ($refused === []) {
			return;
		}

		$this->output->writeln(
			'<error>'.count($refused).' file(s) of the set refused; their objects were written without them.</error>'
		);
	}//end refusedFiles()

	/**
	 * The words for an outcome.
	 *
	 * @param string $outcome `created`, `adopted` or `kept`.
	 *
	 * @return string
	 */
	public function word(string $outcome): string {
		if ($outcome === 'kept') {
			return 'already there';
		}

		return $outcome;
	}//end word()
}//end class

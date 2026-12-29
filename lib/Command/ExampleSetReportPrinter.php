<?php

/**
 * OpenRegister example-set install report printer
 *
 * Prints the report of an example-set install: what arrived per part and per
 * type, what is left, what went wrong and the new passwords.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use Symfony\Component\Console\Output\OutputInterface;

/**
 * Writes the install report of an example set to the command output.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
final class ExampleSetReportPrinter {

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
	 * Print what the install did, what went wrong and the new passwords.
	 *
	 * @param array<string, mixed> $report The installer's report.
	 * @param OutputInterface      $output The command output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function print(array $report, OutputInterface $output): void {
		$this->printParts(report: $report, output: $output);
		$this->printTypes(types: $report['types'], output: $output);

		if ($report['files'] > 0) {
			$output->writeln('Files attached: '.$report['files']);
		}

		$this->printOutstanding(report: $report, output: $output);
		$this->printPasswords(passwords: $report['passwords'], output: $output);
	}//end print()

	/**
	 * Print the outcome of every register, group, account and other part the set wrote, part by part.
	 *
	 * @param array<string, mixed> $report The installer's report.
	 * @param OutputInterface      $output The command output.
	 *
	 * @return void
	 */
	private function printParts(array $report, OutputInterface $output): void {
		foreach (self::REPORT_PARTS as $part => $word) {
			foreach (($report[$part] ?? []) as $name => $outcome) {
				$output->writeln($word.' '.$name.': '.self::word(outcome: $outcome));
			}
		}
	}//end printParts()

	/**
	 * Print the passwords of the accounts this install made, once.
	 *
	 * @param array<string, string> $passwords The new passwords by uid.
	 * @param OutputInterface       $output    The command output.
	 *
	 * @return void
	 */
	private function printPasswords(array $passwords, OutputInterface $output): void {
		if ($passwords === []) {
			return;
		}

		$output->writeln('New passwords, shown once and stored nowhere:');
		foreach ($passwords as $uid => $password) {
			$output->writeln('  '.$uid.': '.$password);
		}
	}//end printPasswords()

	/**
	 * Print the counts per register and schema.
	 *
	 * @param array<string, array<string, int>> $types  Counts by `<register> <schema>`.
	 * @param OutputInterface                   $output The command output.
	 *
	 * @return void
	 */
	private function printTypes(array $types, OutputInterface $output): void {
		foreach ($types as $type => $counts) {
			$output->writeln(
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
	}//end printTypes()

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
	 * @param OutputInterface      $output The command output.
	 *
	 * @return void
	 */
	private function printOutstanding(array $report, OutputInterface $output): void {
		foreach ($report['left'] as $line) {
			$output->writeln('Left as it is: '.$line);
		}

		foreach (($report['skipped'] ?? []) as $line) {
			$output->writeln('<comment>Skipped (optional): '.$line.'</comment>');
		}

		$this->printProblems(report: $report, output: $output);
		$this->printRefusedFiles(refused: ($report['refusedFiles'] ?? []), output: $output);
	}//end printOutstanding()

	/**
	 * Print what is not written, refused, not on the instance or not kept, one error line each.
	 *
	 * @param array<string, mixed> $report The installer's report.
	 * @param OutputInterface      $output The command output.
	 *
	 * @return void
	 */
	private function printProblems(array $report, OutputInterface $output): void {
		$problems = [
			'Not written: '          => $report['dropped'],
			'File refused: '         => ($report['refusedFiles'] ?? []),
			'Not on the instance: '  => $report['missing'],
			'Written but not kept: ' => $report['lost'],
		];
		foreach ($problems as $words => $lines) {
			foreach ($lines as $line) {
				$output->writeln('<error>'.$words.$line.'</error>');
			}
		}
	}//end printProblems()

	/**
	 * Print how many of the set's files the instance refused, when any was.
	 *
	 * @param array<int, string> $refused One line per refused file, each naming the file and why.
	 * @param OutputInterface    $output  The command output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
	 */
	private function printRefusedFiles(array $refused, OutputInterface $output): void {
		if ($refused === []) {
			return;
		}

		$output->writeln(
			'<error>'.count($refused).' file(s) of the set refused; their objects were written without them.</error>'
		);
	}//end printRefusedFiles()

	/**
	 * The words for an outcome.
	 *
	 * @param string $outcome `created`, `adopted` or `kept`.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public static function word(string $outcome): string {
		if ($outcome === 'kept') {
			return 'already there';
		}

		return $outcome;
	}//end word()
}//end class

<?php

/**
 * OpenRegister credential shares run
 *
 * The operator's choices for one `openregister:credentials:shares-to-grants`
 * run and what it counted: the credentials read, the outcome lines printed
 * and how many of those failed.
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
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;

/**
 * One run of the credential shares to grants command.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
 */
final class CredentialSharesRun {

	/**
	 * Credentials read.
	 *
	 * @var integer
	 */
	private int $credentials = 0;

	/**
	 * Outcome lines printed.
	 *
	 * @var integer
	 */
	private int $lines = 0;

	/**
	 * Outcome lines that failed.
	 *
	 * @var integer
	 */
	private int $failed = 0;

	/**
	 * Hold the operator's choices for this run.
	 *
	 * @param bool $apply    Whether the run writes.
	 * @param bool $rollback Whether the run revokes the grants an earlier run made.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The two run options of the command
	 */
	public function __construct(
		public readonly bool $apply,
		public readonly bool $rollback,
	) {
	}//end __construct()

	/**
	 * Read the run options from the console input.
	 *
	 * @param InputInterface $input Console input.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
	 */
	public static function fromInput(InputInterface $input): self {
		return new self(
			apply: ((bool)$input->getOption('apply') === true),
			rollback: ((bool)$input->getOption('rollback') === true)
		);
	}//end fromInput()

	/**
	 * Count one credential and its outcome lines, and format them for output.
	 *
	 * @param string                                             $uuid     The credential's uuid.
	 * @param array<int, array{principal: string, outcome: string}> $outcomes The credential's outcome lines.
	 *
	 * @return list<string> One printable line per outcome.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
	 */
	public function record(string $uuid, array $outcomes): array {
		$this->credentials++;
		$printed = [];
		foreach ($outcomes as $outcome) {
			$printed[] = sprintf('%s %s: %s', $uuid, $outcome['principal'], $outcome['outcome']);
			$this->lines++;
			if (str_starts_with($outcome['outcome'], 'failed') === true) {
				$this->failed++;
			}
		}

		return $printed;
	}//end record()

	/**
	 * The closing line: how many credentials and lines were read and how many failed.
	 *
	 * @return string The line.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
	 */
	public function summaryLine(): string {
		$prefix = 'DRY RUN: ';
		if ($this->apply === true) {
			$prefix = '';
		}

		$counted = 'share entries';
		if ($this->rollback === true) {
			$counted = 'migrated grants';
		}

		return sprintf('%s%d credentials, %d %s, %d failed.', $prefix, $this->credentials, $this->lines, $counted, $this->failed);
	}//end summaryLine()

	/**
	 * The counts and options, for the log.
	 *
	 * @return array{credentials: int, lines: int, failed: int, apply: bool, rollback: bool}
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
	 */
	public function logContext(): array {
		return [
			'credentials' => $this->credentials,
			'lines'       => $this->lines,
			'failed'      => $this->failed,
			'apply'       => $this->apply,
			'rollback'    => $this->rollback,
		];
	}//end logContext()

	/**
	 * The command's exit code: a failure when any line failed.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
	 */
	public function exitCode(): int {
		if ($this->failed > 0) {
			return Command::FAILURE;
		}

		return Command::SUCCESS;
	}//end exitCode()
}//end class

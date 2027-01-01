<?php

/**
 * OpenRegister document-store:status command
 *
 * Prints where OpenRegister keeps its managed documents: the root folder, the
 * storage behind it and whether that storage is separate from the instance's
 * primary storage.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Service\File\DocumentStore;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Print the document store: root, backend, storage, mount point, separation and free space.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class DocumentStoreStatusCommand extends Command {
	/**
	 * Constructor.
	 *
	 * @param DocumentStore $documentStore The store to describe.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly DocumentStore $documentStore,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name and describe the command.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'openregister:document-store:status')
			->setDescription(description: 'Show where OpenRegister keeps its documents and on which storage.');
	}//end configure()

	/**
	 * Print the store.
	 *
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int Command::SUCCESS, or Command::FAILURE when the root cannot be read.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is fixed by Symfony Command::execute(); the command reads no input.
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		try {
			$store = $this->documentStore->describe();
		} catch (\Throwable $e) {
			$output->writeln(messages: sprintf('<error>The document store cannot be read: %s</error>', $e->getMessage()));
			return Command::FAILURE;
		}

		$output->writeln(messages: self::report(store: $store));

		return Command::SUCCESS;
	}//end execute()

	/**
	 * The status lines for the described store.
	 *
	 * @param array<string, mixed> $store The store as DocumentStore::describe() gives it.
	 *
	 * @return list<string> One line per property.
	 */
	private static function report(array $store): array {
		return [
			sprintf('Root:        %s', $store['root']),
			sprintf('Backend:     %s (%s)', $store['backend'], $store['backendName']),
			sprintf('Storage:     %s', $store['storageId']),
			sprintf('Mount point: %s', $store['mountPoint']),
			sprintf('Separate:    %s', self::separateText(store: $store)),
			sprintf('Free space:  %s', self::freeText(store: $store)),
		];
	}//end report()

	/**
	 * Whether the store is separate from the instance's primary storage, in words.
	 *
	 * @param array<string, mixed> $store The described store.
	 *
	 * @return string
	 */
	private static function separateText(array $store): string {
		if ($store['separate'] === true) {
			return 'yes, it is separate from the instance\'s primary storage';
		}

		return 'no, it is on the instance\'s primary storage';
	}//end separateText()

	/**
	 * The store's free space, in words.
	 *
	 * @param array<string, mixed> $store The described store.
	 *
	 * @return string
	 */
	private static function freeText(array $store): string {
		if ($store['freeBytes'] === null) {
			return 'not reported by the storage';
		}

		return sprintf('%d bytes', $store['freeBytes']);
	}//end freeText()
}//end class

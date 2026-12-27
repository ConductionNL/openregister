<?php

/**
 * occ openregister:register:files-share: switch a register's opt-in share into Files (#4473).
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\File\RegisterFilesShare;
use OCA\OpenRegister\Service\File\RegisterFilesSharePolicy;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Sets or clears `configuration.filesShare` on a register and reconciles the share at once.
 *
 * `--group=<gid>` (with `--edit` for edit rights) switches it on, `--off` switches it
 * off, and neither only re-runs the check (`--check` says so explicitly). The share
 * is made only when the register's rules already let the group read every object.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
 */
class RegisterFilesShareCommand extends Command {

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registers The register mapper.
	 * @param RegisterFilesShare      $share     Reconciles the share.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly RegisterFilesShare $share,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Configure the command.
	 *
	 * @return void
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'openregister:register:files-share')
			->setDescription(description: "Share a register's files into Files for a group, only when its rules already let that group read them.")
			->addArgument(name: 'register', mode: InputArgument::REQUIRED, description: 'Register id, uuid or slug')
			->addOption(name: 'group', mode: InputOption::VALUE_REQUIRED, description: 'Group to share with (switches it on)')
			->addOption(name: 'edit', mode: InputOption::VALUE_NONE, description: 'Let the group edit, not only read')
			->addOption(name: 'off', mode: InputOption::VALUE_NONE, description: 'Switch the share off')
			->addOption(name: 'check', mode: InputOption::VALUE_NONE, description: 'Only re-run the check and report');
	}//end configure()

	/**
	 * Execute the command.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return int
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		try {
			$register = $this->registers->find(id: (string)$input->getArgument('register'), _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$output->writeln(messages: '<error>No such register: ' . $e->getMessage() . '</error>');
			return Command::FAILURE;
		}

		$configuration = $this->requestedConfiguration(input: $input, configuration: $register->getConfiguration());
		if ($configuration !== $register->getConfiguration()) {
			$register->setConfiguration($configuration);
			$register = $this->registers->update($register);
		}

		return $this->reconcileAndReport(register: $register, output: $output);
	}//end execute()

	/**
	 * The register configuration the options ask for.
	 *
	 * `--off` drops the share (and wins over `--group`); `--group` sets it, read-only
	 * unless `--edit` is given; neither leaves the configuration as it is.
	 *
	 * @param InputInterface       $input         The input.
	 * @param array<string, mixed> $configuration The register's current configuration.
	 *
	 * @return array<string, mixed> The requested configuration.
	 */
	private function requestedConfiguration(InputInterface $input, array $configuration): array {
		if ($input->getOption('off') === true) {
			unset($configuration[RegisterFilesSharePolicy::CONFIG_KEY]);
			return $configuration;
		}

		$group = trim((string)($input->getOption('group') ?? ''));
		if ($group === '') {
			return $configuration;
		}

		$configuration[RegisterFilesSharePolicy::CONFIG_KEY] = ['group' => $group, 'permission' => self::permissionOf(input: $input)];
		return $configuration;
	}//end requestedConfiguration()

	/**
	 * The share permission the options ask for: edit with --edit, read otherwise.
	 *
	 * @param InputInterface $input The command input.
	 *
	 * @return string 'edit' or 'read'.
	 */
	private static function permissionOf(InputInterface $input): string {
		if ($input->getOption('edit') === true) {
			return 'edit';
		}

		return 'read';
	}//end permissionOf()

	/**
	 * Reconcile the share and print its state with the reasons behind it.
	 *
	 * @param Register        $register The register, as saved.
	 * @param OutputInterface $output   The output.
	 *
	 * @return int FAILURE when the share was refused, SUCCESS otherwise.
	 */
	private function reconcileAndReport(Register $register, OutputInterface $output): int {
		$result = $this->share->reconcile(register: $register);
		$output->writeln(messages: 'Files share: ' . $result['state']);
		foreach ($result['reasons'] as $reason) {
			$output->writeln(messages: '  - ' . $reason);
		}

		if ($result['state'] === RegisterFilesShare::REFUSED) {
			return Command::FAILURE;
		}

		return Command::SUCCESS;
	}//end reconcileAndReport()
}//end class

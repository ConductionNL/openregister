<?php

/**
 * Unit tests for CommandOptions: a console command's options read from a JSON file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Command\Support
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

namespace OCA\OpenRegister\Tests\Unit\Command\Support;

use OCA\OpenRegister\Command\Support\CommandOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;

/**
 * The option files equal the constants they replaced, and the reader adds them in order.
 */
final class CommandOptionsTest extends TestCase {

	/**
	 * The temporary option files this test wrote.
	 *
	 * @var list<string>
	 */
	private array $files = [];

	/**
	 * Remove the temporary option files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			unlink($file);
		}
	}//end tearDown()

	/**
	 * Each command's options file, and the sha256 of the OPTIONS constant it replaced,
	 * normalised to name => [mode, description, default].
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function golden(): array {
		return [
			'PruneRetiredSchemasCommand' => ['prune-retired-schemas-options.json', '427aacf3bd5361c4a64a8f1d2c4a132689599cd0c914e83a99e2f4c7906346c2'],
			'ExampleSetInstallCommand' => ['example-set-install-options.json', 'f30c7f82fd841dc947ffcb61fa5660b6f36bf5929e0e9ac2b7a2847be009734e'],
			'DescriptorListCommand' => ['descriptor-list-options.json', 'e8e9b4de30d2d87602563856e742679afcca7b36992cc9181aca23db02c36eaa'],
			'DedupCollidedSchemasCommand' => ['dedup-collided-schemas-options.json', '84b00ba6731bba79557a8246cf44a12c7b3c40d32a13f38fcc5de0daa7c65107'],
			'AdoptLeafOrganisationsCommand' => ['adopt-leaf-organisations-options.json', 'a63b7fad94e12e48022ebfbef824b409efcc50794ad203776e24507cfee8691d'],
			'PurgeObjectCommand' => ['purge-object-options.json', '018205dc25de4f144453870e0c5a82f785744782c8ad364d6cf808a983b46c71'],
			'DocumentStoreMoveCommand' => ['document-store-move-options.json', '891df7ab86cdce6672b89b19a704705ccc376de7e5430ea57d84493fa4782b7a'],
			'ReconcileMagicTablesCommand' => ['reconcile-magic-tables-options.json', '9a7b0eceb683393d6bc7ed67358d818d426d876ddd33817e4c2e4324ee406d87'],
		];
	}//end golden()

	/**
	 * A command's file reads as exactly the options its constant held, in order.
	 *
	 * @param string $file The options file beside the command.
	 * @param string $hash The sha256 of the constant it replaced.
	 *
	 * @return void
	 */
	#[DataProvider('golden')]
	public function testAFileEqualsTheConstantItReplaced(string $file, string $hash): void {
		$options = CommandOptions::read(file: dirname(__DIR__, 4) . '/lib/Command/' . $file);
		$json    = json_encode(value: $options, flags: JSON_THROW_ON_ERROR);

		$this->assertSame(expected: $hash, actual: hash(algo: 'sha256', data: $json));
	}//end testAFileEqualsTheConstantItReplaced()

	/**
	 * Mode names combine into InputOption bits, and a default is carried only where given.
	 *
	 * @return void
	 */
	public function testModesCombineAndDefaultsAreKept(): void {
		$file    = $this->optionsFile(
			options: [
				'slug' => ['mode' => ['required', 'array'], 'description' => 'A slug.'],
				'schema' => ['mode' => ['required'], 'description' => 'A schema.', 'default' => 'organization'],
				'apply' => ['mode' => ['none'], 'description' => 'Write.'],
			]
		);
		$options = CommandOptions::read(file: $file);

		$this->assertSame(expected: (InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY), actual: $options['slug']['mode']);
		$this->assertSame(expected: 'organization', actual: $options['schema']['default']);
		$this->assertNull(actual: $options['apply']['default']);
		$this->assertSame(expected: InputOption::VALUE_NONE, actual: $options['apply']['mode']);
	}//end testModesCombineAndDefaultsAreKept()

	/**
	 * addTo() adds every option to the command, in the file's order, with its mode and default.
	 *
	 * @return void
	 */
	public function testAddToAddsTheOptionsInOrder(): void {
		$command = new Command(name: 'test:options');
		$file    = $this->optionsFile(
			options: [
				'zeta' => ['mode' => ['optional'], 'description' => 'Last by name, first by file.', 'default' => '7'],
				'alpha' => ['mode' => ['none'], 'description' => 'A flag.'],
			]
		);

		CommandOptions::addTo(command: $command, file: $file);

		$definition = $command->getDefinition();
		$this->assertSame(expected: ['zeta', 'alpha'], actual: array_keys($definition->getOptions()));
		$this->assertSame(expected: '7', actual: $definition->getOption(name: 'zeta')->getDefault());
		$this->assertSame(expected: 'A flag.', actual: $definition->getOption(name: 'alpha')->getDescription());
		$this->assertFalse(condition: $definition->getOption(name: 'alpha')->acceptValue());
	}//end testAddToAddsTheOptionsInOrder()

	/**
	 * Write an options file to a temporary path, removed when the test ends.
	 *
	 * @param array<string, mixed> $options The options.
	 *
	 * @return string The path.
	 */
	private function optionsFile(array $options): string {
		$file = tempnam(directory: sys_get_temp_dir(), prefix: 'opts');
		file_put_contents($file, json_encode(value: $options, flags: JSON_THROW_ON_ERROR));
		$this->files[] = $file;

		return $file;
	}//end optionsFile()
}//end class

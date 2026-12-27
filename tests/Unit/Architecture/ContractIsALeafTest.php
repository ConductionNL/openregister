<?php

/**
 * lib/Contract and lib/Kernel/Contracts are the leaves every component may depend on.
 *
 * They hold interfaces and value types only. A contract may name another
 * contract, the entities in lib/Db, an event or an exception, and nothing
 * else of OpenRegister: a contract that reaches a mapper or a service ties
 * every caller of the contract to that class again, which is the coupling
 * the contract exists to remove.
 *
 * lib/Contract is the contract other apps consume (ADR-084), so it holds
 * exactly the published files. Interfaces between OpenRegister's own
 * components live in lib/Kernel/Contracts.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

class ContractIsALeafTest extends TestCase {

	/**
	 * The app's lib directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../lib';

	/**
	 * The files of the published contract.
	 *
	 * @var array<int, string>
	 */
	private const PUBLISHED = [
		'ActingAgentContextInterface.php',
		'BulkBatchDefaults.php',
		'BulkSaveOptions.php',
		'EmailLinkReaderInterface.php',
		'FileTextReaderInterface.php',
		'IdentifierMatchInterface.php',
		'LockRequest.php',
		'LockRunStep.php',
		'ObjectDeletion.php',
		'ObjectEntityInterface.php',
		'ObjectFileReaderInterface.php',
		'ObjectFindOptions.php',
		'ObjectFindTarget.php',
		'ObjectPatch.php',
		'ObjectSaveOptions.php',
		'ObjectSelection.php',
		'ObjectServiceInterface.php',
		'ObjectTaskFields.php',
		'ObjectTaskReaderInterface.php',
		'ObjectTaskRecord.php',
		'ObjectValidationVerdict.php',
		'RegisterSchemaSlugs.php',
		'RegisterSlugResolution.php',
		'RegisterSlugResolverInterface.php',
		'ReplyThreadResolutionInterface.php',
		'SaveActor.php',
		'SavePolicy.php',
		'SearchOptions.php',
		'ToolInvocationRecorderInterface.php',
		'UnlockRequest.php',
	];

	/**
	 * The Kernel contracts that still name a Db entity instead of its Kernel interface.
	 *
	 * The list only shrinks. Once it is empty lib/Kernel depends on nothing
	 * in lib/Db, and lib/Db may implement Kernel interfaces without a cycle.
	 *
	 * @var array<int, string>
	 */
	private const KERNEL_NAMING_DB = [
		'Objects/ContextReaderInterface.php',
		'Objects/ContextSetterInterface.php',
		'Objects/ObjectFinderInterface.php',
		'Objects/ObjectPatchDeleteInterface.php',
		'Objects/ObjectRenderingInterface.php',
		'Objects/ObjectValidationInterface.php',
		'Objects/ObjectWriterInterface.php',
	];

	/**
	 * A Kernel contract names a Kernel entity interface, never a Db class, unless it is still on the shrinking list.
	 *
	 * @return void
	 */
	public function testKernelContractsNameNoDbClassBeyondTheShrinkingList(): void {
		$naming = [];
		// Objects/ holds the roles ObjectOperationsInterface was split into; they keep its Db names.
		$paths = array_merge((array)glob(self::LIB . '/Kernel/Contracts/*.php'), (array)glob(self::LIB . '/Kernel/Contracts/Objects/*.php'));
		foreach ($paths as $path) {
			foreach ($this->referencedClasses(source: (string)file_get_contents((string)$path)) as $class) {
				if (str_starts_with($class, 'OCA\\OpenRegister\\Db\\') === true) {
					$naming[substr((string)$path, strlen(self::LIB . '/Kernel/Contracts/'))] = true;
				}
			}
		}

		$unlisted = array_values(array_diff(array_keys($naming), self::KERNEL_NAMING_DB));
		$this->assertSame([], $unlisted, 'name the Kernel entity interface instead');

		$stale = array_values(
			array_filter(
				self::KERNEL_NAMING_DB,
				fn (string $file): bool => is_file(self::LIB . '/Kernel/Contracts/' . $file) === true
					&& isset($naming[$file]) === false
			)
		);
		$this->assertSame([], $stale, 'no longer names lib/Db: remove it from KERNEL_NAMING_DB');
	}//end testKernelContractsNameNoDbClassBeyondTheShrinkingList()

	/**
	 * Every OpenRegister class a contract names is a contract, an entity, an event or an exception.
	 *
	 * @return void
	 */
	public function testContractsNameOnlyKernelTypes(): void {
		$offenders = [];

		$paths = array_merge((array)glob(self::LIB . '/Contract/*.php'), (array)glob(self::LIB . '/Kernel/Contracts/*.php'));
		foreach ($paths as $path) {
			foreach ($this->referencedClasses(source: (string)file_get_contents((string)$path)) as $class) {
				if ($this->isKernelType(class: $class) === false) {
					$offenders[] = basename((string)$path) . ' → ' . $class;
				}
			}
		}

		$this->assertSame(
			[],
			$offenders,
			'a contract may only name kernel types: ' . implode(', ', $offenders)
		);
	}//end testContractsNameOnlyKernelTypes()

	/**
	 * lib/Contract holds the published contract and nothing else.
	 *
	 * @return void
	 */
	public function testContractHoldsOnlyThePublishedFiles(): void {
		$files = array_map(
			fn (string $path): string => basename($path),
			(array)glob(self::LIB . '/Contract/*.php')
		);
		sort($files);

		$this->assertSame(self::PUBLISHED, $files);
	}//end testContractHoldsOnlyThePublishedFiles()

	/**
	 * The check itself rejects a contract that names a service or a mapper.
	 *
	 * @return void
	 */
	public function testTheCheckRejectsAServiceAndAMapper(): void {
		$source = "<?php\nnamespace OCA\\OpenRegister\\Contract;\n"
			. "use OCA\\OpenRegister\\Service\\ObjectService;\n"
			. "use OCA\\OpenRegister\\Db\\{Schema, SchemaMapper};\n"
			. "interface X { public function a(\\OCA\\OpenRegister\\Event\\ObjectCreatedEvent \$e): void; }\n";

		$rejected = array_values(
			array_filter(
				$this->referencedClasses(source: $source),
				fn (string $class): bool => $this->isKernelType(class: $class) === false
			)
		);

		$this->assertSame(
			['OCA\\OpenRegister\\Service\\ObjectService', 'OCA\\OpenRegister\\Db\\SchemaMapper'],
			$rejected
		);
	}//end testTheCheckRejectsAServiceAndAMapper()

	/**
	 * The OpenRegister classes a source names in use statements or as fully qualified names.
	 *
	 * @param string $source PHP source.
	 *
	 * @return array<int, string> Class names without a leading backslash, in order of appearance.
	 */
	private function referencedClasses(string $source): array {
		$code    = (string)preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $source);
		$classes = [];

		preg_match_all('/^use\s+([^;]+);/m', $code, $uses);
		foreach ($uses[1] as $use) {
			if (preg_match('/^([^{]*)\{([^}]*)\}/', trim($use), $group) === 1) {
				foreach (explode(',', $group[2]) as $member) {
					$classes[] = trim($group[1]) . trim(explode(' as ', $member)[0]);
				}

				continue;
			}

			$classes[] = trim(explode(' as ', $use)[0]);
		}

		$body = (string)preg_replace('/^use\s+[^;]+;/m', '', $code);
		preg_match_all('/\\\\?(OCA\\\\OpenRegister\\\\[A-Za-z0-9_\\\\]+)/', $body, $qualified);
		foreach ($qualified[1] as $name) {
			$classes[] = rtrim($name, '\\');
		}

		$own = array_filter(
			$classes,
			fn (string $class): bool => str_starts_with(ltrim($class, '\\'), 'OCA\\OpenRegister\\') === true
				&& preg_match('/^OCA\\\\OpenRegister\\\\(Contract|Kernel\\\\Contracts)(\\\\|$)/', ltrim($class, '\\')) !== 1
		);

		return array_values(array_unique(array_map(fn (string $class): string => ltrim($class, '\\'), $own)));
	}//end referencedClasses()

	/**
	 * Whether a class is a kernel type: an entity in lib/Db, an event or an exception.
	 *
	 * @param string $class Fully qualified class name.
	 *
	 * @return bool
	 */
	private function isKernelType(string $class): bool {
		if (str_starts_with($class, 'OCA\\OpenRegister\\Event\\') === true
			|| str_starts_with($class, 'OCA\\OpenRegister\\Exception\\') === true
		) {
			return true;
		}

		if ($this->isMappedAsKernel(class: $class) === true) {
			return true;
		}

		if (preg_match('/^OCA\\\\OpenRegister\\\\Db\\\\(\w+)$/', $class, $match) !== 1) {
			return false;
		}

		$path = self::LIB . '/Db/' . $match[1] . '.php';

		return is_file($path) === true
			&& preg_match('/\bextends\s+Entity\b/', (string)file_get_contents($path)) === 1;
	}//end isKernelType()

	/**
	 * Whether the component map files a class under the Kernel component.
	 *
	 * @param string $class Fully qualified class name.
	 *
	 * @return bool
	 */
	private function isMappedAsKernel(string $class): bool {
		$prefix = 'OCA\\OpenRegister\\';
		if (str_starts_with($class, $prefix) === false) {
			return false;
		}

		$file   = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
		$handle = fopen(self::LIB . '/../scripts/component-map.csv', 'r');
		if ($handle === false) {
			return false;
		}

		$kernel = false;
		while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
			if ($row[0] === $file) {
				$kernel = (end($row) === 'Kernel');
				break;
			}
		}

		fclose($handle);

		return $kernel;
	}//end isMappedAsKernel()
}//end class

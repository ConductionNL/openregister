<?php

/**
 * The four orphan validation methods the orphan-auth remediation deleted stay deleted, and their live checks stay.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/orphan-auth-remediation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\BackgroundJob\DestructionListRun;
use OCA\OpenRegister\Service\Archival\DestructionService;
use OCA\OpenRegister\Service\Object\AuditHandler;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCA\OpenRegister\Service\Object\ValidationHandler;
use OCA\OpenRegister\Service\LogService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Each deleted duplicate is absent from its class and called nowhere, and the check that superseded it still exists.
 *
 * The live checks have moved since the remediation: the hold re-check runs in DestructionListRun::destroyObject()
 * (called by DestructionExecutionJob), and bulk validation in ValidationHandler::validateAndSaveObjectsBySchema().
 */
#[CoversNothing]
final class OrphanAuthDuplicatesRemovedTest extends TestCase {

	/**
	 * The deleted duplicate, its former class, and the class and method of the live check that superseded it.
	 *
	 * @return array<string, array{0: class-string, 1: string, 2: class-string, 3: string}>
	 */
	public static function removedDuplicates(): array {
		return [
			'audit-log ownership'    => [AuditHandler::class, 'validateObjectOwnership', LogService::class, 'getLogs'],
			'destruction pre-flight' => [DestructionService::class, 'validateDestructionList', DestructionListRun::class, 'destroyObject'],
			'search-trail reader'    => [SearchQueryHandler::class, 'isSearchTrailsEnabled', SearchQueryHandler::class, 'getEffectiveRecordingMode'],
			'bulk schema validation' => [ValidationHandler::class, 'validateSchemaObjects', ValidationHandler::class, 'validateAndSaveObjectsBySchema'],
		];
	}//end removedDuplicates()

	/**
	 * A deleted duplicate does not come back, nothing calls it on its old receiver, and the live check it duplicated remains.
	 *
	 * @param class-string $class     The class the duplicate lived in.
	 * @param string       $method    The deleted method.
	 * @param class-string $liveClass The class of the live check.
	 * @param string       $live      The live check.
	 *
	 * @spec openspec/specs/orphan-auth-remediation/spec.md#scenario-removing-a-superseded-orphan-does-not-change-runtime-behaviour
	 *
	 * @return void
	 */
	#[DataProvider('removedDuplicates')]
	public function testDuplicateIsGoneAndItsLiveCheckRemains(string $class, string $method, string $liveClass, string $live): void {
		$this->assertFalse((new ReflectionClass($class))->hasMethod($method), $class.'::'.$method.'() was deleted as a superseded orphan and must not come back.');
		$this->assertTrue((new ReflectionClass($liveClass))->hasMethod($live), 'The live check '.$liveClass.'::'.$live.'() that superseded it still exists.');

		$short   = (new ReflectionClass($class))->getShortName();
		$callers = [];
		$files   = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3).'/lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$source = (string) file_get_contents($file->getPathname());
			if (stripos($source, $short) !== false && preg_match('/(?:'.preg_quote(lcfirst($short), '/').'|'.preg_quote($short, '/').')\w*\s*(?:->|::)\s*'.$method.'\(/i', $source) === 1) {
				$callers[] = $file->getPathname();
			}
		}

		$this->assertSame([], $callers, 'Nothing calls '.$short.'::'.$method.'().');
	}//end testDuplicateIsGoneAndItsLiveCheckRemains()
}//end class

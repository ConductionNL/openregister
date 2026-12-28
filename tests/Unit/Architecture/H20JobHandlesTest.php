<?php

/**
 * The deferred lifecycle and notification jobs are named through ProcessesJobHandlesInterface.
 *
 * AutoTransitionQueue and AnnotationNotificationListener hand ProcessesJobHandlesInterface
 * constants to the deferral service instead of the job classes. Each constant
 * must stay exactly the job's class name, or entries are queued under a name
 * nothing runs; and no lib file outside lib/BackgroundJob may name either job.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\BackgroundJob\AnnotationNotificationDispatchJob;
use OCA\OpenRegister\BackgroundJob\AutoTransitionJob;
use OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface;
use OCP\BackgroundJob\QueuedJob;
use OCA\OpenRegister\BackgroundJob\ProcessesJobHandlesInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class H20JobHandlesTest extends TestCase {

	private const LIB = __DIR__ . '/../../../lib';

	private const JOBS = [
		ProcessesJobHandlesInterface::ANNOTATION_NOTIFICATION_DISPATCH => AnnotationNotificationDispatchJob::class,
		ProcessesJobHandlesInterface::AUTO_TRANSITION => AutoTransitionJob::class,
	];

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function jobs(): array {
		$cases = [];
		foreach (self::JOBS as $handle => $class) {
			$cases[$class] = [$handle, $class];
		}

		return $cases;
	}//end jobs()

	#[DataProvider('jobs')]
	public function testTheHandleIsTheJobClass(string $handle, string $class): void {
		$this->assertSame($class, $handle);
		$this->assertContains(QueuedJob::class, class_parents($class), $class . ' is a queued job');
		$this->assertContains(ActorForwardedRunInterface::class, self::wiredTypes(class: $class), $class . ' runs as the forwarded actor through the Kernel port');
	}//end testTheHandleIsTheJobClass()

	/**
	 * The types a class's constructor asks for, including those of the parameter bundles it takes.
	 *
	 * @param string             $class The class.
	 * @param array<string, true> $seen  The classes already read.
	 *
	 * @return list<string>
	 */
	private static function wiredTypes(string $class, array $seen=[]): array {
		$types = [];
		foreach (((new \ReflectionClass($class))->getConstructor()?->getParameters() ?? []) as $parameter) {
			$type    = (string) $parameter->getType();
			$types[] = $type;
			if (class_exists($type) === true && isset($seen[$type]) === false) {
				$types = array_merge($types, self::wiredTypes(class: $type, seen: ($seen + [$type => true])));
			}
		}

		return $types;
	}//end wiredTypes()

	#[DataProvider('jobs')]
	public function testNoFileOutsideBackgroundJobNamesTheJob(string $handle, string $class): void {
		$short = substr($class, (strrpos($class, '\\') + 1));
		$found = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::LIB));
		foreach ($files as $file) {
			$path = str_replace('\\', '/', $file->getPathname());
			if ($file->isFile() === false || str_ends_with($path, '.php') === false
				|| str_contains($path, '/lib/BackgroundJob/') === true
			) {
				continue;
			}

			$code = preg_replace('#/\*.*?\*/|//[^\n]*#s', '', (string) file_get_contents($path));
			if (preg_match('/\b' . $short . '\b/', (string) $code) === 1) {
				$found[] = substr($path, (strpos($path, '/lib/') + 5));
			}
		}

		$this->assertSame([], $found, 'Use ' . $handle . ' through ProcessesJobHandlesInterface instead.');
	}//end testNoFileOutsideBackgroundJobNamesTheJob()
}//end class

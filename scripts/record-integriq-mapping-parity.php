<?php

/**
 * Record what Integriq's copy (the former OpenConnector) of the mapping engine answers for the cases of
 * OpenRegister's mapping goldens (flow-parity-mapping-and-webhooks 1.1 / 1.4).
 *
 * Usage, on an installed Nextcloud with OpenRegister's dev dependencies:
 *   php scripts/record-integriq-mapping-parity.php <integriq checkout> [<nextcloud root>]
 *
 * Writes tests/Unit/Service/fixtures/mapping-integriq-parity.json, which
 * MappingServiceIntegriqParityTest compares OpenRegister's engine against.
 * The script only reads the Integriq checkout; it never writes into it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

use Adbar\Dot;
use Unit\Service\MappingServiceCastGoldenTest;
use Unit\Service\MappingServiceExecuteMappingGoldenTest;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

$connector = rtrim((string)($argv[1] ?? ''), '/');
if ($connector === '' || is_file($connector . '/lib/Service/MappingService.php') === false) {
	fwrite(STDERR, "usage: php scripts/record-integriq-mapping-parity.php <integriq checkout> [<nextcloud root>]\n");
	exit(2);
}

$appRoot = dirname(__DIR__);
$ncRoot  = rtrim((string)($argv[2] ?? dirname($appRoot, 2)), '/');
require_once $ncRoot . '/lib/base.php';
require_once $appRoot . '/vendor/autoload.php';
spl_autoload_register(
	static function (string $class) use ($connector): void {
		$prefix = 'OCA\\Integriq\\';
		if (str_starts_with($class, $prefix) === true) {
			$file = $connector . '/lib/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
			if (is_file($file) === true) {
				require_once $file;
			}
		}
	}
);
// The golden tests hold the case lists; they are not autoloadable.
foreach (['MappingServiceExecuteMappingGoldenTest', 'MappingServiceCastGoldenTest'] as $golden) {
	if (class_exists('Unit\\Service\\' . $golden, false) === false) {
		require_once $appRoot . '/tests/Unit/Service/' . $golden . '.php';
	}
}

// The engine without its collaborators: the cases use no Integriq Twig function.
$serviceClass = new ReflectionClass('OCA\\Integriq\\Service\\MappingService');
$service      = $serviceClass->newInstanceWithoutConstructor();
$twig         = new Environment(new ArrayLoader());
$twig->addExtension(new \OCA\Integriq\Twig\MappingExtension());
$serviceClass->getProperty('twig')->setValue($service, $twig);

/**
 * Run one call, answering its outcome the way the goldens record it.
 *
 * @param callable $call The call.
 *
 * @return array<string, mixed>
 */
$outcome = static function (callable $call): array {
	$warnings = [];
	set_error_handler(
		static function (int $errno, string $message) use (&$warnings): bool {
			$warnings[] = $message;
			return true;
		}
	);
	try {
		$result = $call();
	} catch (Throwable $e) {
		$result = ['threw' => get_class($e), 'message' => $e->getMessage()];
	} finally {
		restore_error_handler();
	}

	if ($warnings !== []) {
		$result['warnings'] = $warnings;
	}

	return json_decode((string)json_encode($result, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), true);
};

$record = ['execute' => [], 'cast' => []];
foreach (MappingServiceExecuteMappingGoldenTest::cases() as $name => [$recipe, $input, $list]) {
	$hydrate = [
		'name' => array_key_exists('name', $recipe) === true ? $recipe['name'] : 'GoldenMapping',
		'mapping' => json_encode($recipe['mapping'] ?? []),
		'passThrough' => $recipe['passThrough'] ?? false,
		'unset' => json_encode($recipe['unset'] ?? []),
		'cast' => json_encode($recipe['cast'] ?? []),
	];
	$record['execute'][$name] = $outcome(
		static fn (): array => ['output' => $service->executeMapping(mapping: $hydrate, input: $input, list: $list)]
	);
}

$values     = (new ReflectionMethod(MappingServiceCastGoldenTest::class, 'values'))->invoke(null);
$handleCast = $serviceClass->getMethod('handleCast');
foreach (MappingServiceCastGoldenTest::cases() as $name => [$cast]) {
	foreach ($values as $label => $value) {
		if ($cast === 'date' && in_array($label, ['null', 'empty', 'one string', 'one int', 'zero int', 'cents', 'date format'], true) === false) {
			continue;
		}

		$dot = new Dot(['f' => $value, 'other' => [1, 2, 3], 'scalar' => 5]);
		$record['cast'][$name][$label] = $outcome(
			static function () use ($handleCast, $service, $dot, $cast): array {
				$handleCast->invoke($service, $dot, 'f', $cast);
				return ['document' => $dot->all(), 'hasKey' => $dot->has('f')];
			}
		);
	}
}

$target = $appRoot . '/tests/Unit/Service/fixtures/mapping-integriq-parity.json';
file_put_contents($target, json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n");
echo 'written ' . count($record['execute']) . ' execute cases and ' . count($record['cast']) . " casts\n";

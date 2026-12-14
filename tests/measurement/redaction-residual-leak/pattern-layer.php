<?php
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Step 2a of the residual-leak measurement, standalone: runs EntityRecognitionHandler::REGEX_PATTERNS (the
// pattern layer, which is all that `hybrid`, the default method, runs on main) over each letter and checks
// every ground-truth occurrence against the detections. No Nextcloud, no storage, no redaction or verifier:
// that is step 2b, which needs the server container.
//
// Usage: php pattern-layer.php [dossier dir]   (prints JSON)

require __DIR__ . '/../../../vendor/autoload.php';

$dir      = ($argv[1] ?? __DIR__ . '/dossier');
$truth    = json_decode((string) file_get_contents($dir . '/ground-truth.json'), true);
$class    = new ReflectionClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler::class);
$patterns = $class->getConstant('REGEX_PATTERNS');

$detected = [];
foreach (glob($dir . '/letter-*.txt') as $file) {
	$letter = basename($file, '.txt');
	$text   = (string) file_get_contents($file);
	foreach ($patterns as $pattern) {
		if (preg_match_all($pattern['pattern'], $text, $matches, PREG_OFFSET_CAPTURE) > 0) {
			foreach ($matches[0] as [$value, $offset]) {
				$detected[$letter][] = ['type' => $pattern['type'], 'value' => $value, 'start' => $offset, 'end' => $offset + strlen($value)];
			}
		}
	}
}

$rows = [];
foreach ($truth['occurrences'] as $occurrence) {
	// Ground-truth offsets are in characters; the regex offsets are in bytes.
	$text  = (string) file_get_contents($dir . '/' . $occurrence['letter'] . '.txt');
	$start = strlen(mb_substr($text, 0, $occurrence['start']));
	$end   = $start + strlen($occurrence['text']);
	$hit   = null;
	foreach (($detected[$occurrence['letter']] ?? []) as $detection) {
		if ($detection['start'] < $end && $detection['end'] > $start) {
			$hit = $detection;
		}
	}

	$rows[] = $occurrence + ['detected' => ($hit !== null), 'detectedAs' => ($hit['type'] ?? null)];
}

$summary = [];
foreach ($rows as $row) {
	$key = $row['type'] . '/' . $row['variant'];
	$summary[$key]['occurrences'] = (($summary[$key]['occurrences'] ?? 0) + 1);
	$summary[$key]['detected']    = (($summary[$key]['detected'] ?? 0) + (int) $row['detected']);
}

ksort($summary);
echo json_encode(['patternTypes' => array_values(array_unique(array_column($patterns, 'type'))), 'perVariant' => $summary, 'rows' => $rows], (JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . "\n";

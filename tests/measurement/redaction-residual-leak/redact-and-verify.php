<?php
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Step 2b of the residual-leak measurement, standalone (no Nextcloud, no storage):
//   1. detection: EntityRecognitionHandler::REGEX_PATTERNS, the pattern layer that `hybrid`, the default
//      method, runs on main (same as pattern-layer.php);
//   2. redaction, as DocumentProcessingHandler does it on main:
//      - text: replacementsFor()'s order (longest needle first), then replaceWordsInTextDocument()'s
//        str_ireplace loop; that method is private, so its two lines are repeated here verbatim;
//      - pdf: PdfTextReplacer::replaceInPdf() with a strict RedactionPlan, called directly;
//   3. RedactionIrreversibilityVerifier::verify() on the written bytes with the redacted values, then
//      withResiduals() with the PDF writer's own residual count, as verifyWrittenCopy() does.
// Then every ground-truth occurrence is looked up in the output's text (the .txt bytes, and the PDF's text
// layer re-extracted with smalot/pdfparser), whitespace-normalised and case-insensitive.
// Production code is not changed. The placeholder text is this script's own ("[TYPE: n]").
//
// Usage: php redact-and-verify.php [dossier dir]   (prints JSON)

require __DIR__ . '/../../../vendor/autoload.php';

use OCA\OpenRegister\Files\Service\File\Pdf\PdfTextReplacer;
use OCA\OpenRegister\Files\Service\File\Pdf\RedactionPlan;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier;
use OCA\OpenRegister\Service\Anonymisation\RedactionOutputMode;
use Psr\Log\NullLogger;

$dir      = ($argv[1] ?? __DIR__ . '/dossier');
$truth    = json_decode((string) file_get_contents($dir . '/ground-truth.json'), true);
$patterns = (new ReflectionClass(EntityRecognitionHandler::class))->getConstant('REGEX_PATTERNS');
$verifier = new RedactionIrreversibilityVerifier();
$pdfTool  = new PdfTextReplacer(logger: new NullLogger());
$parser   = new \Smalot\PdfParser\Parser();

$normalise = static fn (string $text): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));

$letters = [];
foreach (glob($dir . '/letter-*.txt') as $file) {
	$letter = basename($file, '.txt');
	$text   = (string) file_get_contents($file);

	// 1. Detection.
	$replacements = [];
	$n            = 0;
	foreach ($patterns as $pattern) {
		if (preg_match_all($pattern['pattern'], $text, $matches) > 0) {
			foreach ($matches[0] as $value) {
				$needle = trim($value);
				if ($needle !== '' && isset($replacements[$needle]) === false) {
					$replacements[$needle] = '[' . strtoupper($pattern['type']) . ': ' . (++$n) . ']';
				}
			}
		}
	}

	uksort(
		$replacements,
		static function ($left, $right): int {
			return [mb_strlen((string) $right), (string) $left] <=> [mb_strlen((string) $left), (string) $right];
		}
	);

	// 2 + 3, text.
	$outText = $text;
	foreach ($replacements as $original => $replacement) {
		$outText = str_ireplace((string) $original, $replacement, $outText);
	}

	$values     = array_map('strval', array_keys($replacements));
	$textResult = $verifier->verify(bytes: $outText, redactedValues: $values, outputMode: RedactionOutputMode::TEXT);
	$textResult = $verifier->withResiduals(result: $textResult, residualCount: 0);

	// 2 + 3, pdf.
	$pdfResult = null;
	$pdfText   = null;
	$pdfError  = null;
	if (is_file($dir . '/' . $letter . '.pdf') === true) {
		try {
			$redaction = $pdfTool->replaceInPdf(
				pdfBytes: (string) file_get_contents($dir . '/' . $letter . '.pdf'),
				plan: new RedactionPlan(substitutions: $replacements, strict: true)
			);
			$pdfResult = $verifier->verify(bytes: $redaction->bytes, redactedValues: $values, outputMode: RedactionOutputMode::PDF);
			$pdfResult = $verifier->withResiduals(result: $pdfResult, residualCount: count($redaction->residualEntities));
			$pdfText   = $parser->parseContent($redaction->bytes)->getText();
		} catch (Throwable $e) {
			$pdfError = get_class($e) . ': ' . $e->getMessage();
		}
	}

	$letters[$letter] = [
		'redactedValues' => count($values),
		'text'           => ['verdict' => $textResult['verdict'], 'mayBePublished' => $verifier->mayBePublished($textResult), 'output' => $outText],
		'pdf'            => ($pdfResult === null ? ['error' => $pdfError] : ['verdict' => $pdfResult['verdict'], 'mayBePublished' => $verifier->mayBePublished($pdfResult), 'output' => $pdfText]),
	];
}

// Every ground-truth occurrence: still readable in each output?
$rows = [];
foreach ($truth['occurrences'] as $occurrence) {
	$needle = $normalise($occurrence['text']);
	$row    = $occurrence;
	foreach (['text', 'pdf'] as $mode) {
		$output = ($letters[$occurrence['letter']][$mode]['output'] ?? null);
		$row['residual_' . $mode] = ($output === null ? null : str_contains($normalise($output), $needle));
	}

	$rows[] = $row;
}

$summary = ['perEntityType' => [], 'perVariant' => [], 'letters' => []];
foreach ($rows as $row) {
	foreach (['perEntityType' => $row['type'], 'perVariant' => $row['type'] . '/' . $row['variant']] as $group => $key) {
		$summary[$group][$key]['occurrences']  = (($summary[$group][$key]['occurrences'] ?? 0) + 1);
		$summary[$group][$key]['residualText'] = (($summary[$group][$key]['residualText'] ?? 0) + (int) $row['residual_text']);
		$summary[$group][$key]['residualPdf']  = (($summary[$group][$key]['residualPdf'] ?? 0) + (int) $row['residual_pdf']);
	}
}

foreach ($letters as $letter => $result) {
	$residualText = count(array_filter($rows, static fn ($r) => $r['letter'] === $letter && $r['residual_text'] === true));
	$residualPdf  = count(array_filter($rows, static fn ($r) => $r['letter'] === $letter && $r['residual_pdf'] === true));
	$summary['letters'][$letter] = [
		'redactedValues' => $result['redactedValues'],
		'textVerdict'    => $result['text']['verdict'],
		'textResiduals'  => $residualText,
		'pdfVerdict'     => ($result['pdf']['verdict'] ?? ('error: ' . ($result['pdf']['error'] ?? 'no pdf'))),
		'pdfResiduals'   => $residualPdf,
	];
}

ksort($summary['perVariant']);
$cleanButLeaking = static fn (string $mode) => count(
	array_filter(
		$summary['letters'],
		static fn ($l) => $l[$mode . 'Verdict'] === RedactionIrreversibilityVerifier::CLEAN && $l[$mode . 'Residuals'] > 0
	)
);
$summary['totals'] = [
	'occurrences'                 => count($rows),
	'residualText'                => count(array_filter($rows, static fn ($r) => $r['residual_text'] === true)),
	'residualPdf'                 => count(array_filter($rows, static fn ($r) => $r['residual_pdf'] === true)),
	'lettersCleanButLeakingText'  => $cleanButLeaking('text'),
	'lettersCleanButLeakingPdf'   => $cleanButLeaking('pdf'),
];

echo json_encode(['summary' => $summary, 'rows' => $rows], (JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . "\n";

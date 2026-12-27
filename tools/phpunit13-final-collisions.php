<?php
$final = array_flip(array_map('strtolower', file($argv[1], FILE_IGNORE_NEW_LINES)));
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($argv[2], FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
  if ($f->getExtension() !== 'php') continue;
  $t = token_get_all(file_get_contents($f->getPathname()));
  $stack = []; $depth = 0; $pending = null;
  for ($i = 0; $i < count($t); $i++) {
    $tok = $t[$i];
    if (is_array($tok) && $tok[0] === T_CLASS) {
      // look ahead to '{' and see if 'extends' ... TestCase
      $j = $i + 1; $txt = '';
      while ($j < count($t) && $t[$j] !== '{') { $txt .= is_array($t[$j]) ? $t[$j][1] : $t[$j]; $j++; }
      $pending = preg_match('/extends\s+\\\\?([\w\\\\]*TestCase)\b/', $txt) ? 'tc' : 'other';
      continue;
    }
    if ($tok === '{' || (is_array($tok) && in_array($tok[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]))) {
      $depth++;
      if ($pending !== null) { $stack[] = [$depth, $pending]; $pending = null; }
      continue;
    }
    if ($tok === '}') {
      if ($stack && end($stack)[0] === $depth) array_pop($stack);
      $depth--; continue;
    }
    if (is_array($tok) && $tok[0] === T_FUNCTION && $stack && end($stack)[1] === 'tc' && end($stack)[0] === $depth) {
      $j = $i + 1; while (is_array($t[$j]) && $t[$j][0] === T_WHITESPACE) $j++;
      if (is_array($t[$j]) && $t[$j][0] === T_STRING && isset($final[strtolower($t[$j][1])])) {
        echo $f->getPathname(), ':', $t[$j][2], ' ', $t[$j][1], "\n";
      }
    }
  }
}

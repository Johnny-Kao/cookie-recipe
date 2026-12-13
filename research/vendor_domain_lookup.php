<?php
// Research only: compare the pinned upstream class and a minimal candidate.
$root = $argv[1] ?? __DIR__ . '/../build';
$source = $root . '/ComplexTypeTool.php';
$code = file_get_contents($source);
if ($code === false) {
    throw new RuntimeException('Missing upstream class');
}
function replaceOnce($old, $new, $code) {
    if (substr_count($code, $old) !== 1) {
        throw new RuntimeException('Unexpected upstream source: ' . $old);
    }
    return str_replace($old, $new, $code);
}
$candidate = replaceOnce('class ComplexTypeTool', 'class ComplexTypeToolCandidate', $code);
$candidate = replaceOnce(
    "private \$securityVendorDomains = ['virustotal.com', 'hybrid-analysis.com'];",
    "private \$securityVendorDomains = ['virustotal.com' => true, 'hybrid-analysis.com' => true];",
    $candidate
);
$candidate = replaceOnce(
    '$this->securityVendorDomains = $securityVendorDomains;',
    '$this->securityVendorDomains = array_fill_keys(array_filter($securityVendorDomains, \'is_string\'), true);',
    $candidate
);
$candidate = replaceOnce(
    'in_array($domainToCheck, $this->securityVendorDomains, true)',
    'isset($this->securityVendorDomains[$domainToCheck])',
    $candidate
);
file_put_contents($root . '/ComplexTypeToolCandidate.php', $candidate);
require $source;
require $root . '/ComplexTypeToolCandidate.php';
function verifySame($a, $b, $context) {
    if ($a !== $b) {
        throw new RuntimeException('Behavior mismatch: ' . $context);
    }
}
function makePair() {
    return [new ComplexTypeTool(), new ComplexTypeToolCandidate()];
}
function domains($n) {
    $out = [];
    for ($i = 0; $i < $n; ++$i) {
        $out[] = "vendor$i.example.com";
    }
    return $out;
}
function timed($fn) {
    $start = hrtime(true);
    $fn();
    return (hrtime(true) - $start) / 1e6;
}
function median($values) {
    sort($values);
    return $values[intdiv(count($values), 2)];
}
$baseMethod = new ReflectionMethod(ComplexTypeTool::class, 'isLink');
$newMethod = new ReflectionMethod(ComplexTypeToolCandidate::class, 'isLink');
$urls = [
    'https://virustotal.com/example', 'https://hybrid-analysis.com/example',
    'https://sub.vendor0.example.com/example', 'https://vendor0.example.com/example',
    'https://vendor1.example.com/example', 'https://other.example.org/example',
    'HTTPS://VENDOR0.EXAMPLE.COM/example', 'http://vendor0.example.com/example',
    'https://example.com/example', 'https://123/example', 'https://00123/example',
    'https://vendor0.example.com:443/example', 'https://vendor0.example.com./example',
];
$states = [[], ['vendor0.example.com'], ['vendor1.example.com', 'vendor1.example.com'], [],
    ['VENDOR0.EXAMPLE.COM'], ['123'], [123], [null, true, 123, ['vendor0.example.com']],
    ['00123', ''], ['vendor0.example.com', 123], domains(500), []];
[$old, $new] = makePair();
$checks = 0;
foreach ($states as $list) {
    $old->setSecurityVendorDomains($list);
    $new->setSecurityVendorDomains($list);
    foreach ($urls as $url) {
        verifySame($baseMethod->invoke($old, $url), $newMethod->invoke($new, $url), 'membership');
        ++$checks;
        verifySame($old->checkFreeText($url), $new->checkFreeText($url), 'freetext');
        ++$checks;
    }
    $text = implode("\n", $urls);
    verifySame($old->checkFreeText($text), $new->checkFreeText($text), 'batch freetext');
    verifySame($old->checkCSV($text), $new->checkCSV($text), 'batch CSV');
    $checks += 2;
}
$results = [];
foreach ([2, 100, 500, 1000] as $size) {
    [$old, $new] = makePair();
    $list = domains($size);
    $old->setSecurityVendorDomains($list);
    $new->setSecurityVendorDomains($list);
    $inputs = [];
    for ($i = 0; $i < 1000; ++$i) {
        $inputs[] = $i % 2 ? 'https://vendor' . ($i % $size) . '.example.com/item/' . $i : 'https://other' . $i . '.example.org/item';
    }
    $text = implode("\n", $inputs);
    verifySame($old->checkFreeText($text), $new->checkFreeText($text), 'benchmark output');
    $before = $after = $parseBefore = $parseAfter = $setupBefore = $setupAfter = [];
    for ($rep = 0; $rep < 7; ++$rep) {
        $runOld = function () use ($old, $baseMethod, $inputs) {
            foreach ($inputs as $input) {
                $baseMethod->invoke($old, $input);
            }
        };
        $runNew = function () use ($new, $newMethod, $inputs) {
            foreach ($inputs as $input) {
                $newMethod->invoke($new, $input);
            }
        };
        $parseOld = function () use ($old, $text) { $old->checkFreeText($text); };
        $parseNew = function () use ($new, $text) { $new->checkFreeText($text); };
        if ($rep % 2 === 0) {
            $before[] = timed($runOld); $after[] = timed($runNew);
            $parseBefore[] = timed($parseOld); $parseAfter[] = timed($parseNew);
        } else {
            $after[] = timed($runNew); $before[] = timed($runOld);
            $parseAfter[] = timed($parseNew); $parseBefore[] = timed($parseOld);
        }
        $setupBefore[] = timed(function () use ($list) { $o = new ComplexTypeTool(); $o->setSecurityVendorDomains($list); });
        $setupAfter[] = timed(function () use ($list) { $o = new ComplexTypeToolCandidate(); $o->setSecurityVendorDomains($list); });
    }
    $results[] = ['list_size' => $size, 'urls' => count($inputs),
        'lookup_ms' => [median($before), median($after)],
        'freetext_ms' => [median($parseBefore), median($parseAfter)],
        'setup_ms' => [median($setupBefore), median($setupAfter)]];
}
echo json_encode(['php' => PHP_VERSION, 'exact_comparisons' => $checks + count($results), 'median_ms_baseline_candidate' => $results], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;

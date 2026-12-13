<?php
$source = file_get_contents($argv[1]);
$start = strpos($source, '                foreach ($attributes[$k][\'Attribute\'][\'AttributeTag\'] as $k2 => $attributeTag) {', strpos($source, '$cluster_names = $this->GalaxyCluster->find'));
$end = strpos($source, "                if (!empty(\$params['includeEventTags']))", $start);
if ($start === false || $end === false) { throw new RuntimeException('Source block not found'); }
$original = substr($source, $start, $end - $start);
$needle = 'in_array($attributeTag[\'Tag\'][\'name\'], $cluster_names)';
if (substr_count($original, $needle) !== 1) { throw new RuntimeException('Source mismatch'); }
$naive = str_replace($needle, 'isset($clusterNameSet[$attributeTag[\'Tag\'][\'name\']])', $original);
$guarded = str_replace($needle, '($clusterNameSet !== null && is_string($attributeTag[\'Tag\'][\'name\']) ? isset($clusterNameSet[$attributeTag[\'Tag\'][\'name\']]) : ' . $needle . ')', $original);
$setup = <<<'PHP'
$clusterNameSet = [];
foreach ($cluster_names as $name) {
    if (!is_string($name) || is_numeric($name)) {
        $clusterNameSet = null;
        break;
    }
    $clusterNameSet[$name] = true;
}
PHP;
foreach (['baseline' => ['', $original], 'naive' => ['$clusterNameSet = array_flip($cluster_names);', $naive], 'guarded' => [$setup, $guarded]] as $name => [$init, $block]) {
    eval('function ' . $name . '($cluster_names, $attributes) {' . $init . ' foreach ($attributes as $k => $attribute) {' . $block . '} return $attributes; }');
}
function fixture($values) {
    $tags = [];
    foreach ($values as $i => $value) { $tags[$i * 3 + 1] = ['Tag' => ['name' => $value, 'id' => $i]]; }
    return [['Attribute' => ['AttributeTag' => $tags, 'other' => 'unchanged']]];
}
function same($a, $b, $label) {
    if ($a !== $b) { throw new RuntimeException('Mismatch: ' . $label); }
}
$cases = [
    [[], ['ordinary', '1']],
    [['misp-galaxy:test="a"', 'misp-galaxy:test="b"'], ['ordinary', 'misp-galaxy:test="a"', 'MISP-galaxy:test="a"']],
    [['misp-galaxy:test="a"', 'misp-galaxy:test="a"'], ['misp-galaxy:test="a"', 'ordinary']],
    [['01', '1e2', '0'], ['1', '100', '00', 'ordinary']],
    [['', 'ordinary'], [null, false, true, '']],
    [[1, false, null], ['1', 'ordinary', '', true]],
    [['misp-galaxy:test="a"'], [true, null, 0, 'ordinary']],
    [['misp-galaxy:test="a"', '01'], ['1', 'misp-galaxy:test="a"']],
];
$naiveMismatch = 0;
set_error_handler(function ($level, $message) { if ($level === E_WARNING && str_contains($message, 'array_flip')) { return true; } return false; });
foreach ($cases as $i => [$clusters, $tags]) {
    $input = fixture($tags);
    $base = baseline($clusters, $input);
    same($base, guarded($clusters, $input), "fixed case $i");
    if ($base !== naive($clusters, $input)) { ++$naiveMismatch; }
}
restore_error_handler();
if ($naiveMismatch === 0) { throw new RuntimeException('Negative control did not differ'); }
mt_srand(2301);
$pool = ['1','01','1e2','100','0','00','', 'misp-galaxy:test="a"', 'ordinary', 1, false, null, true];
for ($i = 0; $i < 500; ++$i) {
    $clusters = $tags = [];
    for ($j = 0, $n = mt_rand(0, 20); $j < $n; ++$j) { $clusters[] = $pool[mt_rand(0, count($pool)-1)]; }
    for ($j = 0, $n = mt_rand(0, 20); $j < $n; ++$j) { $tags[] = $pool[mt_rand(0, count($pool)-1)]; }
    $input = fixture($tags);
    same(baseline($clusters, $input), guarded($clusters, $input), "random $i");
}
function measure($fn, $clusters, $input) {
    $t = hrtime(true); $fn($clusters, $input); return (hrtime(true) - $t)/1e6;
}
function median($values) { sort($values); return $values[intdiv(count($values), 2)]; }
$results = [];
foreach ([0, 1000, 20000, 50000] as $size) {
    $clusters = [];
    for ($i=0; $i<$size; ++$i) { $clusters[] = 'misp-galaxy:test="cluster-' . $i . '"'; }
    foreach ([10, 100, 1000] as $count) {
        $tags = [];
        for ($i=0; $i<$count; ++$i) { $tags[] = $size && $i % 2 ? $clusters[($i*37)%$size] : 'ordinary-' . $i; }
        $input = fixture($tags);
        $base = baseline($clusters, $input);
        same($base, naive($clusters, $input), 'canonical naive');
        same($base, guarded($clusters, $input), 'canonical guarded');
        $b = $n = $g = [];
        for ($r=0; $r<7; ++$r) {
            if ($r%2) { $g[]=measure('guarded',$clusters,$input); $n[]=measure('naive',$clusters,$input); $b[]=measure('baseline',$clusters,$input); }
            else { $b[]=measure('baseline',$clusters,$input); $n[]=measure('naive',$clusters,$input); $g[]=measure('guarded',$clusters,$input); }
        }
        $results[] = ['clusters'=>$size,'tags'=>$count,'baseline_ms'=>median($b),'naive_ms'=>median($n),'guarded_ms'=>median($g)];
    }
}
echo json_encode(['php'=>PHP_VERSION,'guarded_equivalence_cases'=>520,'naive_edge_mismatches'=>$naiveMismatch,'benchmarks'=>$results], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR), PHP_EOL;

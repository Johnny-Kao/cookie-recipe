<?php
$root = $argv[1];
require $root . '/ComplexTypeTool.php';
function extractMethod($file, $method) {
    $src = file_get_contents($file);
    $start = strpos($src, '    public function ' . $method . '(');
    $end = strpos($src, "\n    /**", $start);
    if ($start === false || $end === false) { throw new RuntimeException('Source method missing: ' . $method); }
    return substr($src, $start, $end - $start);
}
$method = extractMethod($root . '/Event.php', 'handleModuleResult');
$old = <<<'PHP'
                        $freetextResults = array_merge($freetextResults, $complexTypeTool->checkFreeText($value));
                        if (!empty($freetextResults)) {
                            foreach ($freetextResults as &$ft) {
                                $temp = array();
                                foreach ($ft['types'] as $type) {
                                    $temp[$type] = $type;
                                }
                                $ft['event_id'] = $event_id;
                                $ft['types'] = $temp;
                                $ft['comment'] = isset($r['comment']) ? $r['comment'] : false;
                            }
                        }
PHP;
$new = <<<'PHP'
                        foreach ($complexTypeTool->checkFreeText($value) as $ft) {
                            $freetextResults[] = $ft;
                        }
                        $freetextComment = isset($r['comment']) ? $r['comment'] : false;
PHP;
$endOld = '            $resultArray = array_merge($resultArray, $freetextResults);';
$endNew = <<<'PHP'
            foreach ($freetextResults as &$ft) {
                $temp = array();
                foreach ($ft['types'] as $type) {
                    $temp[$type] = $type;
                }
                $ft['event_id'] = $event_id;
                $ft['types'] = $temp;
                $ft['comment'] = $freetextComment;
            }
            unset($ft);
            $resultArray = array_merge($resultArray, $freetextResults);
PHP;
if (substr_count($method, $old) !== 1 || substr_count($method, $endOld) !== 1) {
    throw new RuntimeException('Source patch mismatch');
}
$candidate = str_replace([$old, $endOld], [$new, $endNew], $method);
$candidate = str_replace('$freetextResults = array();', '$freetextResults = array(); $freetextComment = false;', $candidate);
class App { public static function uses($a, $b) {} }
class ClassRegistry {
    public static $warninglist;
    public static $calls = 0;
    public static function init($name) { ++self::$calls; return self::$warninglist; }
}
class WarninglistFixtureBase {
    const TLDS = 'research-tld';
    public $finds = 0;
    public $reads = 0;
    public $trace = [];
    private $db;
    private $mode;
    public function __construct($mode) {
        $this->mode = $mode;
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec('CREATE TABLE lists (id INTEGER PRIMARY KEY, name TEXT); CREATE TABLE entries (list_id INTEGER, value TEXT)');
        $s = $this->db->prepare('INSERT INTO lists VALUES (?, ?)');
        $s->execute([1,self::TLDS]); $s->execute([2,'List of known domains used by automated malware analysis services & security vendors']);
        $this->db->exec("INSERT INTO entries VALUES (1,'com'), (1,'org'), (2,'old.example.com')");
    }
    public function find($kind, $options) {
        ++$this->finds;
        $this->trace[] = ['find', $options];
        if ($this->finds === 3 && $this->mode === 'change') {
            $this->db->exec("UPDATE entries SET value='new.example.com' WHERE list_id=2");
        }
        if ($this->finds === 3 && $this->mode === 'error') { throw new RuntimeException('Synthetic read failure'); }
        $s = $this->db->prepare('SELECT id FROM lists WHERE name=?');
        $s->execute([$options['conditions']['Warninglist.name']]);
        return $s->fetchAll(PDO::FETCH_COLUMN);
    }
    public function getWarninglistEntries($id) {
        ++$this->reads;
        $this->trace[] = ['entries', $id];
        $s = $this->db->prepare('SELECT value FROM entries WHERE list_id=? ORDER BY rowid');
        $s->execute([$id]);
        return $s->fetchAll(PDO::FETCH_COLUMN);
    }
}
$warning = extractMethod($root . '/Warninglist.php', 'fetchTLDLists') . extractMethod($root . '/Warninglist.php', 'fetchSecurityVendorDomains');
eval('class WarninglistFixture extends WarninglistFixtureBase {' . $warning . '}');
eval('class BaselineEvent { public $Warninglist; ' . $method . '}');
eval('class CandidateEvent { public $Warninglist; ' . $candidate . '}');
function runCase($class, $rows, $mode = 'stable') {
    $fixture = new WarninglistFixture($mode);
    ClassRegistry::$warninglist = $fixture;
    ClassRegistry::$calls = 0;
    $obj = new $class();
    gc_collect_cycles();
    memory_reset_peak_usage();
    $startMemory = memory_get_usage(false);
    $t = hrtime(true);
    try { $output = $obj->handleModuleResult(['results'=>$rows], 42); $error = null; }
    catch (RuntimeException $e) { $output = null; $error = $e->getMessage(); }
    $elapsed = (hrtime(true)-$t)/1e6;
    $peak = memory_get_peak_usage(false) - $startMemory;
    return ['peak_bytes'=>$peak,'output'=>$output,'error'=>$error,'finds'=>$fixture->finds,'entry_reads'=>$fixture->reads,'init'=>ClassRegistry::$calls,'trace'=>$fixture->trace,'ms'=>$elapsed];
}
function same($a,$b,$label) {
    if ($a !== $b) { throw new RuntimeException('Mismatch: ' . $label); }
}
function row($value, $types = ['freetext']) { return ['values'=>[$value],'types'=>$types,'comment'=>'research fixture']; }
function median($values) { sort($values); return $values[intdiv(count($values),2)]; }
function compare($rows, $mode = 'stable') {
    $a=runCase(BaselineEvent::class,$rows,$mode);
    $b=runCase(CandidateEvent::class,$rows,$mode);
    foreach (['output','error','finds','entry_reads','init','trace'] as $field) {
        same($a[$field],$b[$field],$mode . ': ' . $field);
    }
    return [$a,$b];
}
$cases = [
    [],
    [row('abc',['text'])],
    [row(''),row('abc',['text'])],
    [row('https://old.example.com/item')],
    [row('https://old.example.com/item'),row('https://new.example.com/item')],
    [row('https://old.example.com/item',['freetext','text']),row('127.0.0.1',['ip-dst']),row('example.com')],
    [row(['host'=>'example.com']),row('test.example.org')],
    [array_merge(row('example.com'),['comment'=>'first']),array_merge(row('!!!'),['comment'=>'last even without results'])],
    [array_merge(row('example.com'),['comment'=>'first']),['values'=>['test.example.org'],'types'=>['freetext']]],
    [row('example.com example.com 127.0.0.1'),array_merge(row('example.com'),['comment'=>null])],
    [['values'=>['example.com','test.example.org'],'types'=>['freetext','text'],'comment'=>'multiple values']],
];
foreach ($cases as $rows) { compare($rows); }
$changes=[row('https://new.example.com/a'),row('https://new.example.com/b')];
compare($changes,'change');
compare($changes,'error');
mt_srand(3014);
$values=['example.com','127.0.0.1','https://old.example.com/a','https://new.example.com/a','!!!','', 'example.com test.example.org', ['host'=>'example.com'], 'a@example.com'];
$types=[['freetext'],['text'],['freetext','text'],['ip-dst']];
for ($i=0;$i<200;++$i) {
    $rows=[];
    for ($j=0,$n=mt_rand(0,20);$j<$n;++$j) {
        $r=row($values[mt_rand(0,count($values)-1)],$types[mt_rand(0,count($types)-1)]);
        if ($j%3===0) { unset($r['comment']); } else {$r['comment']='comment-'.$j;}
        $rows[]=$r;
    }
    compare($rows);
}
$bench=[];
foreach ([1,10,100,500,2000] as $n) {
    $rows=[];
    for ($i=0;$i<$n;++$i) { $rows[]=array_merge(row('https://old.example.com/item/'.$i),['comment'=>'row-'.$i]); }
    $bt=$ct=[];
    for ($rep=0;$rep<7;++$rep) {
        if ($rep%2) {$b=runCase(CandidateEvent::class,$rows);$a=runCase(BaselineEvent::class,$rows);}
        else {$a=runCase(BaselineEvent::class,$rows);$b=runCase(CandidateEvent::class,$rows);}
        foreach (['output','error','finds','entry_reads','init','trace'] as $field) {same($a[$field],$b[$field],'benchmark '.$field);}
        same($a['error'],null,'baseline error');
        $bt[]=$a['ms'];$ct[]=$b['ms'];
    }
    $bench[]=['rows'=>$n,'metadata_finds_both'=>$a['finds'],'entry_reads_both'=>$a['entry_reads'],'baseline_ms'=>median($bt),'candidate_ms'=>median($ct)];
}
$extra = [
    [row('example.com'), ['values'=>['!!!'],'types'=>['freetext'],'comment'=>0]],
    [row('example.com'), ['values'=>['!!!'],'types'=>['freetext'],'comment'=>false]],
    [row('example.com'), ['values'=>['!!!'],'types'=>['freetext'],'comment'=>'']],
    [row('example.com'), ['values'=>['!!!'],'types'=>['freetext'],'comment'=>['nested'=>true]]],
    [row('example.com'), ['values'=>[''],'types'=>['freetext'],'comment'=>'must not overwrite']],
    [row('example.com'), ['values'=>['!!!'],'types'=>['text'],'comment'=>'must not overwrite']],
    [['values'=>['!!!','example.com','test.example.org'],'types'=>['freetext','text'],'comment'=>'multiple']],
    [['values'=>['','example.com'],'type'=>'freetext','comment'=>'single type']],
    [row('hxxps://old[.]example[.]com/a'), row('example.com, 127.0.0.1; a@example.com')],
    [row(['a'=>['example.com','127.0.0.1'],'b'=>true]),row('test.example.org')],
    [row('https://new.example.com/a'),row('https://new.example.com/b'),row('https://old.example.com/c')],
];
foreach ($extra as $rows) { compare($rows); compare($rows,'change'); compare($rows,'error'); }

function makeWorkload($shape, $n) {
    $rows=[];
    if ($shape==='single_large') {
        $values=[];
        for ($i=0;$i<$n;++$i) {$values[]='host'.$i.'.example.com';}
        return [row(implode(' ', $values))];
    }
    for ($i=0;$i<$n;++$i) {
        if ($shape==='mixed' && $i%4!==0) {$rows[]=row('typed-'.$i,['text']); continue;}
        if ($shape==='many_per_row') {
            $values=[];
            for ($j=0;$j<8;++$j) {$values[]='host'.$i.'-'.$j.'.example.com';}
            $rows[]=row(implode(' ',$values));
        } elseif ($shape==='duplicate') {$rows[]=row('example.com example.com 127.0.0.1');}
        elseif ($shape==='empty_results') {$rows[]=row($i%2?'!!!':'host'.$i.'.example.com');}
        elseif ($shape==='typed_only') {$rows[]=row('typed-'.$i,['text']);}
        else {$rows[]=row('host'.$i.'.example.com');}
    }
    return $rows;
}
$shapes=[['single_large',2000],['single_large',10000],['many_per_row',250],['many_per_row',1000],['duplicate',1000],['mixed',2000],['empty_results',2000],['typed_only',2000],['many_rows',5000]];
$extended=[];
foreach ($shapes as [$shape,$n]) {
    $rows=makeWorkload($shape,$n);
    $bt=$ct=$bm=$cm=[];
    for ($rep=0;$rep<7;++$rep) {
        if ($rep%2) {$b=runCase(CandidateEvent::class,$rows);$a=runCase(BaselineEvent::class,$rows);}
        else {$a=runCase(BaselineEvent::class,$rows);$b=runCase(CandidateEvent::class,$rows);}
        foreach (['output','error','finds','entry_reads','init','trace'] as $field) {same($a[$field],$b[$field],$shape.' '.$field);}
        same($a['error'],null,$shape.' error');
        $bt[]=$a['ms'];$ct[]=$b['ms'];$bm[]=$a['peak_bytes'];$cm[]=$b['peak_bytes'];
        unset($a,$b);
    }
    [$a,$b]=compare($rows);
    $extended[]=['shape'=>$shape,'input_rows'=>count($rows),'output_rows'=>count($a['output']),'finds'=>$a['finds'],
        'baseline_ms'=>median($bt),'candidate_ms'=>median($ct),'baseline_peak_bytes'=>median($bm),'candidate_peak_bytes'=>median($cm)];
    unset($a,$b,$rows);
}
echo json_encode(['php'=>PHP_VERSION,'equivalence_cases'=>count($cases)+202+count($extra)*3,'benchmarks'=>$bench,'extended_workloads'=>$extended],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;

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
                        $this->Warninglist = ClassRegistry::init('Warninglist');
                        $complexTypeTool->setTLDs($this->Warninglist->fetchTLDLists());
                        $complexTypeTool->setSecurityVendorDomains($this->Warninglist->fetchSecurityVendorDomains());
PHP;
$new = <<<'PHP'
                        if (!$freetextSetupDone) {
                            $this->Warninglist = ClassRegistry::init('Warninglist');
                            $complexTypeTool->setTLDs($this->Warninglist->fetchTLDLists());
                            $complexTypeTool->setSecurityVendorDomains($this->Warninglist->fetchSecurityVendorDomains());
                            $freetextSetupDone = true;
                        }
PHP;
if (substr_count($method, $old) !== 1 || substr_count($method, '$complexTypeTool = new ComplexTypeTool();') !== 1) {
    throw new RuntimeException('Source patch mismatch');
}
$candidate = str_replace($old, $new, $method);
$candidate = str_replace('$complexTypeTool = new ComplexTypeTool();', '$complexTypeTool = new ComplexTypeTool(); $freetextSetupDone = false;', $candidate);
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
    $t = hrtime(true);
    try { $output = $obj->handleModuleResult(['results'=>$rows], 42); $error = null; }
    catch (RuntimeException $e) { $output = null; $error = $e->getMessage(); }
    return ['output'=>$output,'error'=>$error,'finds'=>$fixture->finds,'entry_reads'=>$fixture->reads,'init'=>ClassRegistry::$calls,'ms'=>(hrtime(true)-$t)/1e6];
}
function same($a,$b,$label) {
    if ($a !== $b) { throw new RuntimeException('Mismatch: ' . $label); }
}
function row($value, $types = ['freetext']) { return ['values'=>[$value],'types'=>$types,'comment'=>'research fixture']; }
function median($values) { sort($values); return $values[intdiv(count($values),2)]; }
$cases = [
    [],
    [row('abc',['text'])],
    [row(''),row('abc',['text'])],
    [row('https://old.example.com/item')],
    [row('https://old.example.com/item'),row('https://new.example.com/item')],
    [row('https://old.example.com/item',['freetext','text']),row('127.0.0.1',['ip-dst']),row('example.com')],
    [row(['host'=>'example.com']),row('test.example.org')],
];
foreach ($cases as $i=>$rows) {
    $a=runCase(BaselineEvent::class,$rows); $b=runCase(CandidateEvent::class,$rows);
    same($a['output'],$b['output'],"stable $i"); same($a['error'],$b['error'],"error $i");
    same($b['finds'],$a['finds'] ? 2:0,"lazy count $i");
    same($b['init'],$a['init'] ? 1:0,"lazy init $i");
}
$changeRows=[row('https://new.example.com/a'),row('https://new.example.com/b')];
$a=runCase(BaselineEvent::class,$changeRows,'change'); $b=runCase(CandidateEvent::class,$changeRows,'change');
if ($a['output'] === $b['output'] || $a['error'] !== null || $b['error'] !== null) { throw new RuntimeException('Update negative control did not produce expected divergence'); }
$ea=runCase(BaselineEvent::class,$changeRows,'error'); $eb=runCase(CandidateEvent::class,$changeRows,'error');
if ($ea['error'] !== 'Synthetic read failure' || $eb['error'] !== null) { throw new RuntimeException('Error control did not diverge'); }
$bench=[];
foreach ([1,10,100,500] as $n) {
    $rows=[];
    for ($i=0;$i<$n;++$i) { $rows[]=row('https://old.example.com/item/'.$i); }
    $bt=$ct=[];
    for ($rep=0;$rep<7;++$rep) {
        if ($rep%2) {$b=runCase(CandidateEvent::class,$rows);$a=runCase(BaselineEvent::class,$rows);}
        else {$a=runCase(BaselineEvent::class,$rows);$b=runCase(CandidateEvent::class,$rows);}
        same($a['output'],$b['output'],'benchmark');
        same($a['error'],null,'baseline error'); same($b['error'],null,'candidate error');
        same($a['finds'],2*$n,'baseline reads');same($b['finds'],2,'candidate reads');
        $bt[]=$a['ms'];$ct[]=$b['ms'];
    }
    $bench[]=['rows'=>$n,'baseline_find'=>$a['finds'],'candidate_find'=>$b['finds'],'baseline_entry_reads'=>$a['entry_reads'],'candidate_entry_reads'=>$b['entry_reads'],'baseline_ms'=>median($bt),'candidate_ms'=>median($ct)];
}
echo json_encode(['php'=>PHP_VERSION,'static_cases'=>count($cases),'update_equivalence'=>'FAIL (expected divergence)','late_read_error_equivalence'=>'FAIL (expected divergence)','benchmarks'=>$bench],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;

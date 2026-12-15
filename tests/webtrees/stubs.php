<?php
// Imitation minimale de webtrees 2.2 pour tester le module hors ligne
namespace Fisharebest\Webtrees {
 class Collection2 extends \ArrayObject { function pluck($k){ return array_map(fn($r)=>$r->$k, (array)$this); } }
 class Q { public $rows; function __construct(public $name){ $this->rows = &DB::$data[$name]; $this->f=[]; } public $f;
  function where($c,$o=null,$v=null){ if($c instanceof \Closure){ $sub=new Q($this->name); $sub->or=true; $c($sub); $fs=$sub->f; $this->f[]=fn($r)=>array_reduce($fs,fn($a,$f)=>$a||$f($r),false); return $this;}
    if($v===null){$v=$o;$o='=';} $this->f[]=function($r)use($c,$o,$v){$x=$r->$c ?? null; switch($o){case '=':return (string)$x===(string)$v;case '<>':return (string)$x!==(string)$v;case '>':return $x>$v;case 'LIKE':$re='/^'.str_replace('%','.*',preg_quote($v,'/')).'$/s';return (bool)preg_match($re,(string)$x);} return false;}; return $this; }
  public $or=false; function orWhere($c,$o=null,$v=null){ return $this->where($c,$o,$v);} 
  function whereIn($c,$vals){ $vals=array_map('strval',$vals); $this->f[]=fn($r)=>in_array((string)$r->$c,$vals,true); return $this; }
  function select($c){return $this;} function selectRaw($c){return $this;} function groupBy($c){return $this;} function orderBy($c){return $this;}
  function filtered(){ return array_values(array_filter($this->rows, fn($r)=>array_reduce($this->f, fn($a,$f)=>$a&&$f($r), true))); }
  function get(){ return new Collection2($this->filtered()); } function first(){ return $this->filtered()[0] ?? null; }
  function pluck($k){ return array_map(fn($r)=>$r->$k, $this->filtered()); } function count(){ return count($this->filtered()); }
  function max($k){ $v=array_map(fn($r)=>$r->$k,$this->filtered()); return $v?max($v):null; }
  function delete(){ $keep=[]; foreach($this->rows as $r){ if(!array_reduce($this->f, fn($a,$f)=>$a&&$f($r), true)) $keep[]=$r; } $this->rows=$keep; }
  function insert($rows){ foreach($rows as $r) $this->rows[]=(object)$r; } }
 class DB { static $data=[]; static function table($n){ self::$data[$n] ??= []; return new Q($n);} static function schema(){ return new class{function hasTable($t){return true;} function drop($t){} function create($t,$f){}};} }
 class Auth { static $role='manager'; static $user; static function isManager($t){return self::$role==='manager';} static function check(){return self::$role!=='visitor';} static function user(){ return self::$user ??= new class{ public $p=[]; function getPreference($k,$d=''){return $this->p[$k]??$d;} function setPreference($k,$v){$this->p[$k]=$v;} }; }
  static function checkIndividualAccess($i){ if(!$i) throw new \Exception('404'); return $i;} static function checkComponentAccess(...$a){} }
 class FlashMessages { static function addMessage($m,$t=''){} }
 class I18N { static function translate($s,...$a){ $s=$GLOBALS['TR'][$s] ?? $s; return sprintf($s,...$a);} static function number($n){return (string)$n;} static function plural($a,$b,$n,...$x){return vsprintf($n==1?$a:$b,$x);} }
 class Tree { function __construct(public $i=1){} function id(){return $this->i;} function name(){return 'arbre';} }
 class Fact { function __construct(public $tag,public $lab,public $d,public $p,public $v=''){} function tag(){return 'INDI:'.$this->tag;} function canShow(){return true;} function label(){return $this->lab;}
   function date(){ $d=$this->d; return new class($d){ function __construct(public $d){} function isOK(){return $this->d!=='';} function display(){return "<span>{$this->d}</span>";} }; }
   function place(){ $p=$this->p; return new class($p){ function __construct(public $p){} function shortName(){return $this->p;} }; } function value(){return $this->v;} }
 class Individual { function __construct(public $x,public $t){} function xref(){return $this->x;} function tree(){return $this->t;} function canShow(){return $this->x!=='PRIV';} function canShowName(){return $this->canShow();}
  function fullName(){return '<span class="NAME">Nom&nbsp;'.$this->x.'</span>';} function lifespan(){return '<span>19'.(crc32($this->x)%90+10).'</span>–';} function url(){return '/fiche/'.$this->x;}
  function sex(){ return $GLOBALS['SEX'][$this->x] ?? 'M'; } function isDead(){ return !isset($GLOBALS['ALIVE'][$this->x]); }
  function getEstimatedDeathDate(){ $y=$GLOBALS['EDY'][$this->x] ?? 0; return new class($y){ function __construct(public $y){} function minimumJulianDay(){ return $this->y ? (int)(2451545+($this->y-2000)*365.25) : 0; } }; }
  function getAllNames(){ $sn=$GLOBALS['SURN'][$this->x] ?? 'NOM'; return [['surn'=>$sn, 'surname'=>ucwords(strtolower($sn)), 'givn'=>$GLOBALS['GIVN'][$this->x] ?? ('Jean-'.$this->x)]]; } function getPrimaryName(){ return 0; }
  function facts($f=[],$s=false){ if (in_array('OBJE',(array)$f,true)) { $u=$GLOBALS['ARMS'][$this->x] ?? ''; if($u==='') return [];
     $file=new class($u){ function __construct(public $u){} function type(){return 'coat';} function isImage(){return true;} function imageUrl($w,$h,$fit){return $this->u;} };
     $media=new class($file){ function __construct(public $file){} function canShow(){return true;} function mediaFiles(){return [$this->file];} };
     return [new class($media){ function __construct(public $m){} function target(){return $this->m;} }]; }
   return [new Fact('BIRT','Naissance','1 JAN 1920','Lausanne'), new Fact('OCCU','Profession','','', 'Horloger'), new Fact('NAME','Nom','','')]; } function spouseFamilies(){return [];} function displayImage(...$a){return '';} function findHighlightedMediaFile(){ return $this->x==='I1' ? new class{ function isImage(){return true;} function imageUrl($w,$h,$f){return 'photo.jpg';} } : null; } }
 class Registry { static $made=[]; static function individualFactory(){ return new class{ function make($x,$t,$g=null){ return ($x===''||$x==='NONE')?null:new Individual($x,$t);} }; }
  static function filesystem(){ return new class{ function data(){ return new class{ static $f=[]; function fileExists($p){return isset(self::$f[$p]);} function read($p){return self::$f[$p];} function write($p,$c){self::$f[$p]=$c;} function delete($p){unset(self::$f[$p]);} }; } }; }
  static function container(){ return new class{ function get($c){ return new class{ function findByComponent(...$a){ return new class{ function first($f){ return new \Fisharebest\Webtrees\Module\RelationshipsChartModule(); } }; } }; } }; } }
 class Validator { function __construct(public $a){} static function attributes($r){return new self($r->attr);} static function queryParams($r){return new self($r->query);} static function parsedBody($r){return new self($r->body);}
  function tree(){return $this->a['tree'];} function string($k,$d=null){ return (string)($this->a[$k] ?? $d); } }
 class View { static function registerNamespace($n,$p){ $GLOBALS['viewpath'][$n]=$p; } }
 class Menu { function __construct(public $label,public $link,public $class='',public $attrs=[]){} }
}
namespace Fisharebest\Webtrees\Http\Exceptions { class HttpAccessDeniedException extends \Exception {} }
namespace Fisharebest\Webtrees\Services { class ModuleService {} }
namespace Illuminate\Database\Schema { class Blueprint {} }
namespace Illuminate\Support { class Collection extends \ArrayObject {} }
namespace Psr\Http\Message { interface ResponseInterface {} interface ServerRequestInterface {} }
namespace Fisharebest\Webtrees\Module {
 abstract class AbstractModule { public $prefs=[]; function name(){return '_aboville-sosa_';} function getPreference($k,$d=''){return $this->prefs[$k]??$d;} function setPreference($k,$v){$this->prefs[$k]=$v;}
   function viewResponse($v,$d){ return new \Resp(view($v,$d)); } }
 interface ModuleCustomInterface{} interface ModuleSidebarInterface{} interface ModuleTabInterface{} interface ModuleChartInterface{}
 class RelationshipsChartModule { function chartUrl($i,$p){ return '/parente/'.$i->xref().'/'.$p['xref2']; } }
 trait ModuleCustomTrait{} trait ModuleSidebarTrait{}
 trait ModuleChartTrait { function chartUrl($i,$p=[]){ return '/toile/'.$i->xref().'?'.http_build_query($p);} function chartUrlAttributes(){return ['rel'=>'nofollow'];} }
}
namespace {
 class Resp implements Psr\Http\Message\ResponseInterface { function __construct(public $body,public $headers=[]){} function withAddedHeader($k,$v){ $c=clone $this; $c->headers[$k][]=$v; return $c; } }
 function e($s){return htmlspecialchars((string)$s, ENT_QUOTES);} function csrf_field(){return '<input type="hidden" name="_csrf" value="x">';}
 function route($n,$p=[]){ return '/r/'.$n.'?'.http_build_query($p);} function response($b){return new Resp($b);} function redirect($u){return new Resp('', ['Location'=>[$u]]);}
 function view($name,$data=[]){ if(str_starts_with($name,'components/')) return '<select name="'.$data['name'].'"><option>'.($data['individual'] ? $data['individual']->xref() : '').'</option></select>';
   [$ns,$v]=explode('::',$name); extract($data); ob_start(); include $GLOBALS['viewpath'][$ns].$v.'.phtml'; return ob_get_clean(); }
 class Req implements Psr\Http\Message\ServerRequestInterface { function __construct(public $attr=[], public $query=[], public $body=[]){} }
}
namespace {
/** Données de la Toile : chemins de la référence $k, plus les données communes */
function toile1($json, $k = 0) { $a = json_decode((string) $json, true); if (!$a) { return null; }
  return ($a['sets'][$k]['data'] ?? ['paths' => [], 'nodes' => [], 'dna' => 0, 'mar' => []]) + $a; }
}

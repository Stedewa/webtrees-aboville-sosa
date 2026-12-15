<?php
require __DIR__.'/stubs.php';
use Fisharebest\Webtrees\{DB,Individual,Tree};
$m = require __DIR__ . '/../../module.php'; $m->boot(); $m->prefs['schema']='3'; $tree=new Tree(1);
$F=fn($id,$h,$w,...$k)=>(object)['f_file'=>1,'f_id'=>$id,'f_husb'=>$h,'f_wife'=>$w,'f_gedcom'=>implode('',array_map(fn($c)=>"1 CHIL @$c@\n",$k))];
DB::$data['families']=[$F('F1','I2','I3','I1'),$F('F2','I4','I5','I2'),$F('F3','I6','I7','I3'),$F('F10','I20','I21','I4','I6','I8'),$F('F11','I8','I9','I60'),
  $F('F12','I60','SP','I61')];
$years=['I1'=>1980,'I2'=>1950,'I3'=>1952,'I4'=>1921,'I5'=>1923,'I6'=>1925,'I7'=>1926,'I20'=>1890,'I8'=>1928,'I9'=>1930,'I60'=>1955,'SP'=>1957,'I61'=>1985];
DB::$data['individuals']=array_map(fn($x)=>(object)['i_file'=>1,'i_id'=>$x,'i_gedcom'=>"1 SEX M\n"],array_merge(array_keys($years),['I21']));
$jd=fn($y)=>(int)(2451545+($y-2000)*365.25);
DB::$data['dates']=[]; foreach($years as $x=>$y) DB::$data['dates'][]=(object)['d_file'=>1,'d_gid'=>$x,'d_fact'=>'BIRT','d_julianday1'=>$jd($y),'jd'=>$jd($y)];
DB::$data['dates'][]=(object)['d_file'=>1,'d_gid'=>'F10','d_fact'=>'MARR','d_julianday1'=>$jd(1915),'jd'=>$jd(1915)];
DB::$data['change']=[]; DB::$data['user_setting']=[]; DB::$data['sosa_aboville']=[];
$m->prefs['site_1']=json_encode([['x'=>'I1','p'=>true]]);
foreach(['I60','I4'] as $X){ $i=new Individual($X,$tree); file_put_contents("side_$X.html",$m->getSidebarContent($i)); file_put_contents("tab_$X.html",$m->getTabContent($i));
 preg_match('#class="sa-data">(.*?)</script>#s',file_get_contents("tab_$X.html"),$mm); $d=toile1($mm[1]);
 echo "$X : ADN total ",$d['dna']," ; "; foreach($d['paths'] as $p) echo $p['g'],' ',implode('>',$p['n']),' d=',$p['d'],' co=',implode('/',array_map(fn($e)=>$e[3],$p['e'])),' | '; echo "\n";
 echo "  I21 année: ", json_encode($d['nodes']['I21']['y']??null), ' est ', json_encode($d['nodes']['I21']['e']??null), "\n"; }
echo strip_tags(preg_replace('/\s+/',' ',file_get_contents('side_I60.html'))) ? '' : '';
preg_match_all('#<span class="badge[^>]*>(.*?)</span>\s*</span>#s', file_get_contents('side_I60.html'), $mm); echo "badge: ", trim(strip_tags($mm[1][0] ?? '')), "\n";
preg_match('#sa-num">(.*?)</span>\s*</span>#s', file_get_contents('side_I4.html'), $mm); echo "Sosa I4: ", trim(preg_replace('/\s+/',' ',strip_tags($mm[1] ?? ''))), "\n";

<?php
require __DIR__.'/stubs.php';
use Fisharebest\Webtrees\{DB,Individual,Tree};
$m = require __DIR__ . '/../../module.php'; $m->boot(); $m->prefs['schema']='3'; $tree=new Tree(1);
$F=fn($id,$h,$w,...$k)=>(object)['f_file'=>1,'f_id'=>$id,'f_husb'=>$h,'f_wife'=>$w,'f_gedcom'=>implode('',array_map(fn($c)=>"1 CHIL @$c@\n",$k))];
DB::$data['families']=[$F('F1','I2','I3','I1','SIS'),$F('F2','I4','I5','I2','I30'),$F('F3','I6','I7','I3','W30'),$F('F8','I30','W30','I50','BRO'),$F('F20','MARI','I50','ENF'),
 $F('F30','I1','EP','K'),$F('F31','BP1','BP2','EP','EPS'),$F('F32','EPS','X1','NEV'),$F('F33','NEV','I50sp','Z')];
$ids=['I1','I2','I3','I4','I5','I6','I7','I30','W30','I50','BRO','MARI','ENF','EP','K','BP1','BP2','EPS','X1','NEV','I50sp','Z','SIS'];
DB::$data['individuals']=array_map(fn($x)=>(object)['i_file'=>1,'i_id'=>$x,'i_gedcom'=>"1 SEX M\n"],$ids); DB::$data['dates']=[]; DB::$data['change']=[]; DB::$data['user_setting']=[]; DB::$data['sosa_aboville']=[];
$m->prefs['site_1']=json_encode([['x'=>'I1','p'=>true]]);
$i=new Individual('MARI',$tree);
file_put_contents('side.html',$m->getSidebarContent($i)); file_put_contents('tab.html',$m->getTabContent($i));
preg_match('#class="sa-data">(.*?)</script>#s',file_get_contents('tab.html'),$mm); $d=toile1($mm[1]);
foreach($d['paths'] as $p) echo $p['g'],' ',implode('>',$p['n']),' [',implode(' ',array_map(fn($e)=>$e[0].$e[2],$p['e'])),"]\n";

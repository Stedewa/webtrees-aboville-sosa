<?php
require __DIR__.'/stubs.php';
require __DIR__ . '/../../module.php';
use Fisharebest\Webtrees\{DB,Auth,Individual,Tree};
$m = require __DIR__ . '/../../module.php';
$m->boot(); $m->prefs['schema']='3';
$tree=new Tree(1);
$F=fn($id,$h,$w,...$k)=>(object)['f_file'=>1,'f_id'=>$id,'f_husb'=>$h,'f_wife'=>$w,'f_gedcom'=>implode('',array_map(fn($c)=>"1 CHIL @$c@\n",$k))];
DB::$data['families']=[$F('F1','I2','I3','I1','SIS'),$F('F2','I4','I5','I2','I30'),$F('F3','I6','I7','I3'),$F('F8','I30','W30','I50'),$F('F20','MARI','I50','ENF'),
 $F('F30','I1','EP','K'),$F('F31','BP1','BP2','EP'),$F('F40','K','KE','PE'),$F('F41','CG1','CG2','KE'),$F('F50','LIEU',null,'I4','HAB')];
$ind=[]; foreach(['I1','I2','I3','I4','I5','I6','I7','I30','W30','I50','MARI','ENF','EP','K','BP1','BP2','KE','PE','CG1','CG2','SIS','LIEU','HAB'] as $x) $ind[]=(object)['i_file'=>1,'i_id'=>$x,'i_gedcom'=>"0 @$x@ INDI\n".($x==='LIEU'?"1 SEX X\n":"1 SEX M\n")];
DB::$data['individuals']=$ind; DB::$data['dates']=[]; DB::$data['change']=[]; DB::$data['user_setting']=[]; DB::$data['sosa_aboville']=[];
$m->prefs['site_1']=json_encode([['x'=>'I1','p'=>true],['x'=>'EP','p'=>false]]);
$out=[];
foreach(['MARI','I50','CG1','I4','I1','LIEU','HAB'] as $X){
  $i=new Individual($X,$tree);
  $out[$X]=['side'=>$m->getSidebarContent($i),'tab'=>$m->getTabContent($i)];
}
file_put_contents('side_MARI.html',$out['MARI']['side']); file_put_contents('tab_MARI.html',$out['MARI']['tab']);
file_put_contents('side_I4.html',$out['I4']['side']); file_put_contents('tab_I4.html',$out['I4']['tab']);
// données de la toile
foreach(['MARI','I4','HAB'] as $X){ preg_match('#<script type="application/json" class="sa-data">(.*?)</script>#s',$out[$X]['tab'],$mm); $d=toile1($mm[1]??'null');
 echo "$X : ".count($d['paths']??[])." chemins ; "; foreach(array_slice($d['paths']??[],0,4) as $p) echo $p['g'].':'.implode('>',$p['n']).'  '; echo "\n"; }
echo "MARI num: "; preg_match('#"MARI":\{[^}]*\}#u', $out['MARI']['tab'], $mm); echo $mm[0]??'-', "\n";
// faits, graphe, actions
$r=$m->getFactsAction(new Req(['tree'=>$tree],['xref'=>'I4'])); echo strip_tags($r->body),"\n";
$r=$m->getChartAction(new Req(['tree'=>$tree],['xref'=>'MARI','ref'=>'EP'])); file_put_contents('chart.html',$r->body); echo "chart ok ",strlen($r->body),"\n";
// 7.1 : référence hors des listes (lien depuis un autre module) = référence temporaire
$r=$m->getChartAction(new Req(['tree'=>$tree],['xref'=>'I1','ref'=>'I4'])); preg_match('#<script type="application/json" class="sa-data">(.*?)</script>#s',$r->body,$mm); $d=toile1($mm[1]??'null');
echo "chart ref temporaire I4 : ",count($d['paths']??[])," chemin(s), choisie=",preg_match('#<option value="I4"\s+selected#',$r->body)?'oui':'non',", tmp=",json_encode(json_decode($mm[1]??'null',true)['sets'][0]['tmp']??null),"\n";
$r=$m->getChartAction(new Req(['tree'=>$tree],['xref'=>'I1','ref'=>'<x>'])); echo "chart ref invalide : ",preg_match('#<option value="I1"\s+selected#',$r->body)?'première référence':'?',"\n";
$r=$m->postChartAction(new Req(['tree'=>$tree],[],['xref'=>'MARI','ref'=>'I1'])); echo "redirect ",$r->headers['Location'][0],"\n";
echo "menu: ",$m->chartMenu(new Individual('I1',$tree))->label," / tab: ",$m->tabTitle(),"\n";
Auth::$role='visitor'; $r=$m->postAddAction(new Req(['tree'=>$tree],[],['xref'=>'K','back'=>'K'])); echo "cookie: ",$r->headers['Set-Cookie'][0]??'-',"\n";
Auth::$role='member'; foreach(['K','PE','CG1','I30'] as $x) $m->postAddAction(new Req(['tree'=>$tree],[],['xref'=>$x,'back'=>$x])); echo "membre: ",Auth::user()->p['sosa_aboville_1'],"\n";
$s=$m->getSidebarContent(new Individual('SIS',$tree)); echo "membre bloc ok ", substr_count($s,'sa-branch'), " branches\n";
Auth::$role='manager'; $m->postTreatAction(new Req(['tree'=>$tree],[],['a'=>'i','u'=>'i','x'=>'n'])); $t=$m->getTabContent(new Individual('HAB',$tree)); preg_match('#class="sa-data">(.*?)</script>#s',$t,$mm); $d=toile1($mm[1]); echo "lieu normal → HAB: ",count($d['paths'])," chemins, num ",$d['nodes']['HAB']['m'],"\n";

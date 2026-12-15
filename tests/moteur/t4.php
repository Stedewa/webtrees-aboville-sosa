<?php
require __DIR__ . '/../../src/TreeGraph.php'; require __DIR__ . '/../../src/Numbering.php';
use AbovilleSosa\{TreeGraph,Numbering};
function check($fam,$pedis,$sexes,$treat,$C,$label){
 $g=TreeGraph::fromRows($fam,[],$pedis,$sexes,$treat,'s'); $r=Numbering::compute($g,$C); $up=array_map(fn($v)=>$v['up'],$r);
 $bad=0; foreach($r as $x=>$v){ if($x===$C) continue; $b=$g->branches((string)$x,$C,$up,100000);
   foreach(['dir','col','ind'] as $t){ if(count($b[$t]['list'])!=$v[$t]){$bad++; if($bad<6) echo "  $x $t calc={$v[$t]} list=".count($b[$t]['list'])."\n";} } }
 echo "$label: ".count($r)." apparentés, écarts $bad\n"; return [$g,$r];
}
// petit arbre lisible
$F=fn($id,$h,$w,...$k)=>(object)['f_id'=>$id,'f_husb'=>$h,'f_wife'=>$w,'f_gedcom'=>implode('',array_map(fn($c)=>"1 CHIL @$c@\n",$k))];
$fam=[$F('F1','I2','I3','I1','I40'),$F('F2','I4','I5','I2','I30'),$F('F8','I30','I31','I50'),$F('F9','LIEU',null,'I4','I77'),$F('F12','I2','I3','I99')];
$sexes=[(object)['i_id'=>'LIEU','i_gedcom'=>"1 SEX X\n"]];
$pedis=[(object)['i_id'=>'I99','i_gedcom'=>"1 FAMC @F12@\n2 PEDI adopted\n"]];
foreach(['i'=>'indirect','n'=>'normal','x'=>'ignoré'] as $t=>$lab){
 [$g,$r]=check($fam,$pedis,$sexes,['a'=>$t,'u'=>$t,'x'=>$t],'I1',"lieu+adoption $lab");
 foreach(['I40','I50','I99','I77','LIEU'] as $x) if(isset($r[$x])) echo "   $x num='{$r[$x]['num']}' dir={$r[$x]['dir']} col={$r[$x]['col']} ind={$r[$x]['ind']}\n";
}
// aléatoire avec implexes, adoptions et sexes U
mt_srand(11); $fam=[]; $pedis=[]; $sexes=[]; $gen=[['A0','A1','A2','A3','A4','A5','A6','A7']]; $id=0;
for($l=1;$l<6;$l++){ $prev=$gen[$l-1]; $cur=[]; for($k=0;$k<8;$k++){ $h=$prev[mt_rand(0,7)]; $w=$prev[mt_rand(0,7)]; if($h===$w) continue; $c1="L{$l}_".(2*$k); $c2="L{$l}_".(2*$k+1); $f='F'.(++$id);
 $fam[]=(object)['f_id'=>$f,'f_husb'=>$h,'f_wife'=>$w,'f_gedcom'=>"1 CHIL @$c1@\n1 CHIL @$c2@\n"]; $cur[]=$c1;$cur[]=$c2;
 if(mt_rand(0,5)==0) $pedis[]=(object)['i_id'=>$c2,'i_gedcom'=>"1 FAMC @$f@\n2 PEDI adopted\n"]; } $gen[]=array_slice(array_merge($cur,$cur),0,8); }
foreach(['A2','A5','L2_3'] as $u) $sexes[]=(object)['i_id'=>$u,'i_gedcom'=>"1 SEX U\n"];
$C=end($gen)[0];
check($fam,$pedis,$sexes,['a'=>'i','u'=>'i','x'=>'i'],$C,'aléatoire indirect');
check($fam,$pedis,$sexes,['a'=>'n','u'=>'i','x'=>'i'],$C,'aléatoire adoption normale');
check($fam,$pedis,$sexes,['a'=>'x','u'=>'x','x'=>'x'],$C,'aléatoire ignorés');

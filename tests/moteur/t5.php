<?php
require __DIR__ . '/../../src/TreeGraph.php'; require __DIR__ . '/../../src/Numbering.php';
use AbovilleSosa\{TreeGraph,Numbering};
$F=fn($id,$h,$w,...$k)=>(object)['f_id'=>$id,'f_husb'=>$h,'f_wife'=>$w,'f_gedcom'=>implode('',array_map(fn($c)=>"1 CHIL @$c@\n",$k))];
// C=I1 ; parents I2xI3 ; grand-parents I4xI5 ; oncle I30 -> cousine I50 mariée à MARI ; I1 marié à EP (parents BP1xBP2) ; enfant de I1 : K, marié à KE (parents CG1xCG2), petit-enfant PE
$fam=[$F('F1','I2','I3','I1'),$F('F2','I4','I5','I2','I30'),$F('F8','I30','W30','I50'),$F('F20','MARI','I50'),
 $F('F30','I1','EP','K'),$F('F31','BP1','BP2','EP'),$F('F40','K','KE','PE'),$F('F41','CG1','CG2','KE')];
$g=TreeGraph::fromRows($fam,[],[],[],['a'=>'i','u'=>'i','x'=>'i'],'s');
$r=Numbering::compute($g,'I1');
$relC=[]; foreach($r as $x=>$v) if($v['path']) $relC[$x]=$v['path'];
foreach(['EP','BP1','MARI','CG1','W30'] as $X){ $al=$g->alliances($g->bloodPaths($X),$relC);
 echo "$X : "; foreach($al['list'] as $p){ echo implode('>',$p['nodes']),' [',implode(' ',array_map(fn($e)=>$e[0].$e[2],$p['edges'])),'] | ';} echo "\n"; }

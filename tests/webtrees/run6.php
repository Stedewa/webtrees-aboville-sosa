<?php
// v6 : descendants communs, mariages, décès, armoiries, réglages de la Toile, actions sans rechargement
require __DIR__.'/stubs.php';
use Fisharebest\Webtrees\{DB,Auth,Individual,Tree};
$m = require __DIR__ . '/../../module.php'; $m->boot(); $m->prefs['schema']='3'; $tree=new Tree(1);
$F=fn($id,$h,$w,...$k)=>(object)['f_file'=>1,'f_id'=>$id,'f_husb'=>$h,'f_wife'=>$w,'f_gedcom'=>implode('',array_map(fn($c)=>"1 CHIL @$c@\n",$k))];
// P0 x W0 (patriarche, armoiries) -> A1, B1 ; A1 x WA -> A2 -> A3 -> C (référence) ; B1 x WB -> B2 -> B3 -> X (fiche)
// C x CE -> K ; X x XE -> L ; K x L -> Z (descendant commun)
DB::$data['families']=[$F('F0','P0','W0','A1','B1'),$F('FA1','A1','WA','A2'),$F('FA2','A2','WA2','A3'),$F('FA3','A3','WA3','C'),
 $F('FB1','B1','WB','B2'),$F('FB2','B2','WB2','B3'),$F('FB3','B3','WB3','X'),$F('FC','C','CE','K'),$F('FX','X','XE','L'),$F('FKL','K','L','Z')];
$years=['P0'=>1800,'W0'=>1803,'A1'=>1825,'B1'=>1828,'WA'=>1827,'A2'=>1852,'WA2'=>1856,'A3'=>1880,'WA3'=>1884,'C'=>1910,'WB'=>1830,'B2'=>1855,'WB2'=>1858,'B3'=>1884,'WB3'=>1887,'X'=>1915,'CE'=>1912,'XE'=>1918,'K'=>1940,'L'=>1945,'Z'=>1970];
$sex=['W0'=>'F','WA'=>'F','WA2'=>'F','WA3'=>'F','WB'=>'F','WB2'=>'F','WB3'=>'F','CE'=>'F','XE'=>'F','L'=>'F'];
$GLOBALS['SEX']=$sex; $GLOBALS['ALIVE']=['Z'=>1,'L'=>1]; $GLOBALS['EDY']=['K'=>2015];
foreach(array_keys($years) as $x) $GLOBALS['SURN'][$x] = isset($sex[$x]) ? 'AUTRE'.$x : 'DEWARRAT';
foreach(['B1','B2','B3','X'] as $x) $GLOBALS['SURN'][$x]='de Warrat';
$GLOBALS['SURN']['L']='de Warrat';
$GLOBALS['ARMS']=['P0'=>'armes.png'];
DB::$data['individuals']=array_map(fn($x)=>(object)['i_file'=>1,'i_id'=>$x,'i_gedcom'=>"1 SEX ".($sex[$x]??'M')."\n"],array_keys($years));
$jd=fn($y)=>(int)(2451545+($y-2000)*365.25);
DB::$data['dates']=[]; foreach($years as $x=>$y) DB::$data['dates'][]=(object)['d_file'=>1,'d_gid'=>$x,'d_fact'=>'BIRT','d_julianday1'=>$jd($y),'jd'=>$jd($y)];
foreach(['P0'=>1870,'W0'=>1880,'A1'=>1890,'B1'=>1900,'A2'=>1920,'B2'=>1930,'A3'=>1950,'B3'=>1960,'C'=>1990,'X'=>1985] as $x=>$y) DB::$data['dates'][]=(object)['d_file'=>1,'d_gid'=>$x,'d_fact'=>'DEAT','d_julianday1'=>$jd($y),'jd'=>$jd($y)];
foreach(['F0'=>1824,'FA1'=>1850,'FB1'=>1853,'FC'=>1938,'FX'=>1943,'FKL'=>1968] as $f=>$y) DB::$data['dates'][]=(object)['d_file'=>1,'d_gid'=>$f,'d_fact'=>'MARR','d_julianday1'=>$jd($y),'jd'=>$jd($y)];
DB::$data['change']=[]; DB::$data['user_setting']=[]; DB::$data['sosa_aboville']=[];
$m->prefs['site_1']=json_encode([['x'=>'C','p'=>true],['x'=>'P0','p'=>false]]);
$i=new Individual('X',$tree);
if (getenv('LANGUE')) { $GLOBALS['TR'] = $m->customTranslations(getenv('LANGUE')); }
$side=$m->getSidebarContent($i); $tab=$m->getTabContent($i);
file_put_contents('side_X.html',$side); file_put_contents('tab_X.html',$tab);
preg_match('#class="sa-data">(.*?)</script>#s',$tab,$mm); $d=toile1($mm[1]);
foreach($d['paths'] as $p) echo $p['g'],' ',implode('>',$p['n']),' t=',$p['t'],' b=',$p['b'],"\n";
echo 'mar ',json_encode($d['mar']),"\n";
foreach(['X','B3','K','Z','A3'] as $x) echo $x,' ',json_encode(array_intersect_key($d['nodes'][$x]??[],array_flip(['s','d','de','lv','ao','ai','ae','al']))),"\n";
echo 'defaults ',json_encode($d['defaults']),' save ',$d['save'] !== '' ? 'oui' : 'non',"\n";
echo 'bloc: ',substr_count($side,'sa-item'),' items, des ', substr_count($side,'Descendants communs'), ', outils ', substr_count($side,'sa-rm'), ', réglages ', substr_count($side,'sa-settings'), "\n";
// actions sans rechargement
$r=$m->postPublicAction(new Req(['tree'=>$tree],[],['xref'=>'P0','ajax'=>'1'])); echo 'public ',$r->body,"\n";
$r=$m->postReorderAction(new Req(['tree'=>$tree],[],['list'=>'site','order'=>'P0,C','ajax'=>'1'])); echo 'ordre ',$r->body,' ',$m->prefs['site_1'],"\n";
$r=$m->postRemoveAction(new Req(['tree'=>$tree],[],['xref'=>'P0','list'=>'site','ajax'=>'1'])); echo 'retrait ',$r->body,' ',$m->prefs['site_1'],"\n";
$r=$m->postToileDefaultsAction(new Req(['tree'=>$tree],[],['settings'=>json_encode(['by'=>12,'life'=>true,'ypc'=>'7.5','rot'=>90,'img'=>'a','zz'=>1])])); echo 'défauts ',$r->body,"\n";
Auth::$role='visitor'; $r=$m->postRemoveAction(new Req(['tree'=>$tree],[],['xref'=>'K','list'=>'me','ajax'=>'1'])); echo 'visiteur ',$r->body,' ',$r->headers['Set-Cookie'][0]??'-',"\n";
Auth::$role='manager';
$r=$m->getToileAction(new Req(['tree'=>$tree],['xref'=>'X','ref'=>'A2'])); $j=json_decode($r->body,true); echo 'recherche A2 : ',$j['ok']?'ok':'non',' ',count($j['set']['data']['paths']),' chemins, tmp ',json_encode($j['set']['tmp']),"\n";
$r=$m->getToileAction(new Req(['tree'=>$tree],['xref'=>'X','ref'=>'PRIV'])); echo 'recherche privée : ',$r->body,"\n";
preg_match('#class="sa-data">(.*?)</script>#s',$tab,$mm); $a=json_decode($mm[1],true); echo 'références dans l onglet : ',implode(',',array_column($a['sets'],'ref')),' ; noms X : ',$a['sets'][0]['data']['nodes']['X']['gn'],' / ',$a['sets'][0]['data']['nodes']['X']['sn'],"\n";
echo 'variantes ', json_encode(\AbovilleSosa\AbovilleSosaModule::looseNames('de Warrat')), json_encode(\AbovilleSosa\AbovilleSosaModule::looseNames('DEWARRAT')), json_encode(\AbovilleSosa\AbovilleSosaModule::looseNames('Dé-Wärrat')),"\n";

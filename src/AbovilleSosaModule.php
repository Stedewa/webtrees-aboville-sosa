<?php

declare(strict_types=1);

namespace AbovilleSosa;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Http\Exceptions\HttpAccessDeniedException;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Menu;
use Fisharebest\Webtrees\Module\ModuleChartInterface;
use Fisharebest\Webtrees\Module\ModuleChartTrait;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Module\ModuleSidebarInterface;
use Fisharebest\Webtrees\Module\ModuleSidebarTrait;
use Fisharebest\Webtrees\Module\ModuleTabInterface;
use Fisharebest\Webtrees\Module\RelationshipsChartModule;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\View;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * Module « Sosa.d'Aboville » pour webtrees 2.2 :
 * bloc latéral de la fiche individu, onglet « Toile » et graphe « Toile ».
 */
class AbovilleSosaModule extends AbstractModule implements ModuleCustomInterface, ModuleSidebarInterface, ModuleTabInterface, ModuleChartInterface
{
    use ModuleCustomTrait;
    use ModuleSidebarTrait;
    use ModuleChartTrait;

    private const TABLE       = 'sosa_aboville';
    private const SCHEMA      = '3';
    private const DATA_FOLDER = 'sosa-aboville/';
    private const MAX_PERSO   = 3;
    private const DAY         = 86400;
    private const KEEP_DAYS   = 30;
    private const COOKIE      = 'sosa_aboville_';
    private const SIDE_LIST   = 20;
    private const MAX_ALLIANCES = 200;

    private int $tab_order = 99;

    /** @var array<int,TreeGraph> */
    private array $graphs = [];

    /** @var array<int,string> */
    private array $stamps = [];

    /** @var array<string,mixed> cache par requête (branches, lignes) */
    private array $memo = [];

    // ------------------------------------------------------------------
    // Identité
    // ------------------------------------------------------------------

    public function title(): string
    {
        return 'Sosa-d\'Aboville';
    }

    public function description(): string
    {
        return I18N::translate('Sosa and d’Aboville numbering, branches, ancestry and descendancy.');
    }

    public function customModuleAuthorName(): string
    {
        return 'Stedewa';
    }

    public function customModuleSupportUrl(): string
    {
        return 'https://github.com/Stedewa/webtrees-aboville-sosa';
    }

    public function customModuleLatestVersionUrl(): string
    {
        return 'https://raw.githubusercontent.com/Stedewa/webtrees-aboville-sosa/main/latest-version.txt';
    }

    public function customModuleVersion(): string
    {
        return '7.2.0';
    }

    public function resourcesFolder(): string
    {
        return __DIR__ . '/../resources/';
    }

    /**
     * Traductions : resources/lang/<langue>.po (textes sources en anglais).
     * « de-CH » utilise de.po s'il n'existe pas de de-CH.po.
     *
     * @return array<string,string>
     */
    public function customTranslations(string $language): array
    {
        foreach ([$language, strtolower(explode('-', $language)[0])] as $lang) {
            $file = $this->resourcesFolder() . 'lang/' . basename($lang) . '.po';
            if (is_file($file)) {
                return self::readPo((string) file_get_contents($file));
            }
        }

        return [];
    }

    /**
     * Lecture simple d'un fichier .po (msgid / msgstr, chaînes sur plusieurs lignes).
     *
     * @return array<string,string>
     */
    public static function readPo(string $po): array
    {
        $out  = [];
        $id   = null;
        $str  = null;
        $cur  = '';
        $save = static function () use (&$out, &$id, &$str): void {
            if ($id !== null && $id !== '' && $str !== null && $str !== '') {
                $out[$id] = $str;
            }
        };
        $unq = static fn (string $q): string => stripcslashes(substr($q, 1, -1));

        foreach (preg_split('/\R/', $po) ?: [] as $line) {
            $line = trim($line);
            if (str_starts_with($line, 'msgid ')) {
                $save();
                $id  = $unq(substr($line, 6));
                $str = null;
                $cur = 'id';
            } elseif (str_starts_with($line, 'msgstr ')) {
                $str = $unq(substr($line, 7));
                $cur = 'str';
            } elseif (str_starts_with($line, '"')) {
                if ($cur === 'id') {
                    $id .= $unq($line);
                } elseif ($cur === 'str') {
                    $str .= $unq($line);
                }
            }
        }
        $save();

        return $out;
    }

    public function boot(): void
    {
        View::registerNamespace($this->name(), $this->resourcesFolder() . 'views/');

        if ($this->getPreference('schema') !== self::SCHEMA) {
            try {
                $schema = DB::schema();
                if ($schema->hasTable(self::TABLE)) {
                    $schema->drop(self::TABLE); // les numéros sont recalculés
                }
                $schema->create(self::TABLE, static function (Blueprint $table): void {
                    $table->integer('tree_id');
                    $table->string('cujus', 20);
                    $table->string('xref', 20);
                    $table->string('num', 255)->default('');
                    $table->string('alt', 512)->default('');
                    $table->text('path');
                    $table->double('up')->default(0);
                    $table->double('br_dir')->default(0);
                    $table->double('br_col')->default(0);
                    $table->double('br_ind')->default(0);
                    $table->primary(['tree_id', 'cujus', 'xref']);
                });
                $this->setPreference('schema', self::SCHEMA);
            } catch (Throwable $ex) {
                // nouvel essai à la prochaine requête
            }
        }
    }

    // ------------------------------------------------------------------
    // Bloc latéral
    // ------------------------------------------------------------------

    public function defaultSidebarOrder(): int
    {
        return 1;
    }

    public function hasSidebarContent(Individual $individual): bool
    {
        return true;
    }

    public function getSidebarContent(Individual $individual): string
    {
        $tree = $individual->tree();
        $refs = $this->visibleRefs($tree);

        $this->ensureComputed($tree, array_column($refs, 'xref'));
        $this->scheduleDailyRecalculation($tree);

        $entries = [];
        foreach ($refs as $i => $ref) {
            $entries[] = $this->entry($individual, $ref, $i === 0);
        }

        $need = [$individual->xref()];
        foreach ($entries as $e) {
            $need[] = $e['xref'];
            array_push($need, ...($e['row']['path'] ?? []));
            foreach ($e['groups'] as $g) {
                foreach ($g['list'] as $b) {
                    array_push($need, ...$b['path']);
                }
            }
        }
        $this->preloadIndividuals($tree, $need);

        $role     = $this->role($tree);
        $inList   = in_array($individual->xref(), array_column($refs, 'xref'), true);
        $personal = $this->personalList($tree);
        $siteList = $role === 'manager' ? $this->siteList($tree) : [];

        $addSign = null;
        if (!$inList && $individual->canShow()) {
            if ($role === 'manager') {
                $addSign = '+';
            } elseif ($role === 'member') {
                $addSign = count($personal) < self::MAX_PERSO ? '+' : '⇄';
            } else {
                $addSign = $personal === [] ? '+' : '⇄';
            }
        }

        $this->preloadIndividuals($tree, array_merge($personal, array_column($siteList, 'x')));

        return view($this->name() . '::sidebar', [
            'module'     => $this,
            'tree'       => $tree,
            'individual' => $individual,
            'entries'    => $entries,
            'role'       => $role,
            'add_sign'   => $addSign,
            'personal'   => $personal,
            'site_list'  => $siteList,
            'treat'      => $this->treatment(),
            'stats'      => $this->graph($tree, false)->stats($individual->xref()),
            'calculated' => $this->lastCalculation($tree),
        ]);
    }

    // ------------------------------------------------------------------
    // Onglet « 🕸️ Toile »
    // ------------------------------------------------------------------

    public function tabTitle(): string
    {
        return I18N::translate('Links & S.-d\'A.');
    }

    public function defaultTabOrder(): int
    {
        return 99;
    }

    public function getTabOrder(): int
    {
        return $this->tab_order ?? $this->defaultTabOrder();
    }

    public function setTabOrder(int $tab_order): void
    {
        $this->tab_order = $tab_order;
    }

    public function hasTabContent(Individual $individual): bool
    {
        return true;
    }

    public function isGrayedOut(Individual $individual): bool
    {
        return false;
    }

    public function canLoadAjax(): bool
    {
        return false;
    }

    public function supportedFacts(): Collection
    {
        return new Collection();
    }

    /** Chargement de l'onglet par AJAX (exigé par l'interface des onglets de webtrees 2.2) */
    public function getTabAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree       = Validator::attributes($request)->tree();
        $xref       = Validator::queryParams($request)->string('xref', '');
        $individual = Auth::checkIndividualAccess(Registry::individualFactory()->make($xref, $tree));

        return response($this->getTabContent($individual));
    }

    public function getTabContent(Individual $individual): string
    {
        $tree = $individual->tree();
        $refs = $this->visibleRefs($tree);
        $this->ensureComputed($tree, array_column($refs, 'xref'));

        $sets = [];
        foreach ($refs as $i => $ref) {
            $sets[] = $this->toileSet($individual, $this->entry($individual, $ref, $i === 0));
        }

        return view($this->name() . '::tab', [
            'module'     => $this,
            'tree'       => $tree,
            'individual' => $individual,
            'sets'       => $sets,
            'shared'     => $this->toileShared($individual),
        ]);
    }

    /**
     * Une référence de la Toile : nom, numéro de la fiche, chemins.
     *
     * @param array<string,mixed> $entry
     *
     * @return array<string,mixed>
     */
    public function toileSet(Individual $individual, array $entry, bool $tmp = false): array
    {
        $ref = Registry::individualFactory()->make($entry['xref'], $individual->tree());

        return [
            'ref'  => $entry['xref'],
            'name' => self::plainName($ref, $entry['xref']),
            'num'  => $entry['row']['num'] ?? '',
            'self' => $entry['self'],
            'tmp'  => $tmp,
            'data' => $this->toileData($individual, $entry),
        ];
    }

    /**
     * Données communes de la Toile (adresses, réglages).
     *
     * @return array<string,mixed>
     */
    public function toileShared(Individual $individual): array
    {
        $tree = $individual->tree();

        return [
            'self'     => $individual->xref(),
            'tree'     => $tree->name(),
            'now'      => (int) date('Y'),
            'facts'    => route('module', ['module' => $this->name(), 'action' => 'Facts', 'tree' => $tree->name(), 'xref' => 'XREFX']),
            'search'   => route('module', ['module' => $this->name(), 'action' => 'Toile', 'tree' => $tree->name(), 'xref' => $individual->xref(), 'ref' => 'REFX']),
            'defaults' => $this->toileDefaults(),
            'save'     => Auth::isManager($tree) ? route('module', ['module' => $this->name(), 'action' => 'ToileDefaults', 'tree' => $tree->name()]) : '',
            'date'     => I18N::translate('Exported on %s', self::today()),
        ];
    }

    /** Date du jour dans la langue de l'utilisateur */
    private static function today(): string
    {
        try {
            return Registry::timestampFactory()->now()->isoFormat('LL');
        } catch (Throwable $ex) {
            return date('Y-m-d');
        }
    }

    /** Toile : liens avec un individu de référence choisi dans le champ de recherche (JSON) */
    public function getToileAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree       = Validator::attributes($request)->tree();
        $individual = Auth::checkIndividualAccess(Registry::individualFactory()->make(Validator::queryParams($request)->string('xref', ''), $tree));
        $refX       = Validator::queryParams($request)->string('ref', '');
        $ref        = self::isXref($refX) ? Registry::individualFactory()->make($refX, $tree) : null;

        if (!$ref instanceof Individual || !$ref->canShow()) {
            return $this->json(['ok' => false]);
        }

        $this->ensureComputed($tree, [$refX], true);
        $entry = $this->entry($individual, ['xref' => $refX, 'src' => 'tmp', 'public' => false], false);

        return $this->json(['ok' => true, 'set' => $this->toileSet($individual, $entry, true)]);
    }

    // ------------------------------------------------------------------
    // Graphe « Toile » (menu Graphes)
    // ------------------------------------------------------------------

    public function chartTitle(Individual $individual): string
    {
        return I18N::translate('Kinship web');
    }

    public function chartMenu(Individual $individual): Menu
    {
        return new Menu(I18N::translate('Kinship web'), $this->chartUrl($individual), $this->chartMenuClass(), $this->chartUrlAttributes());
    }

    public function chartMenuClass(): string
    {
        return 'menu-chart-relationship';
    }

    public function getChartAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree       = Validator::attributes($request)->tree();
        $xref       = Validator::queryParams($request)->string('xref', '');
        $refX       = Validator::queryParams($request)->string('ref', '');
        $individual = Auth::checkIndividualAccess(Registry::individualFactory()->make($xref, $tree));

        Auth::checkComponentAccess($this, ModuleChartInterface::class, $tree, Auth::user());

        $refs = $this->visibleRefs($tree);
        $this->ensureComputed($tree, array_column($refs, 'xref'));

        $k = -1;
        foreach ($refs as $i => $r) {
            if ($r['xref'] === $refX) {
                $k = $i;
            }
        }

        // Référence absente des listes (lien depuis un autre module, p. ex. Scripts4Webtrees) :
        // référence temporaire, comme le champ de recherche de l'onglet
        $tmp = false;
        if ($k < 0 && self::isXref($refX)) {
            $ri = Registry::individualFactory()->make($refX, $tree);
            if ($ri instanceof Individual && $ri->canShow()) {
                $this->ensureComputed($tree, [$refX], true);
                $refs[] = ['xref' => $refX, 'src' => 'tmp', 'public' => false];
                $k      = count($refs) - 1;
                $tmp    = true;
            }
        }
        $k = max(0, $k);

        $entry = $refs === [] ? null : $this->entry($individual, $refs[$k], $k === 0 && !$tmp);
        $this->preloadIndividuals($tree, array_column($refs, 'xref'));
        $sets = $entry === null || $entry['self'] ? [] : [$this->toileSet($individual, $entry, $tmp)];

        return $this->viewResponse($this->name() . '::chart', [
            'title'      => I18N::translate('Kinship web') . ' — ' . self::plainName($individual),
            'tree'       => $tree,
            'module'     => $this,
            'individual' => $individual,
            'refs'       => $refs,
            'k'          => $k,
            'entry'      => $entry,
            'sets'       => $sets,
            'shared'     => $this->toileShared($individual),
        ]);
    }

    /** Formulaire du graphe : choix de la fiche et de la référence */
    public function postChartAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree       = Validator::attributes($request)->tree();
        $xref       = Validator::parsedBody($request)->string('xref', '');
        $ref        = Validator::parsedBody($request)->string('ref', '');
        $individual = Auth::checkIndividualAccess(Registry::individualFactory()->make($xref, $tree));

        return redirect($this->chartUrl($individual, self::isXref($ref) ? ['ref' => $ref] : []));
    }

    /** Infobulle : faits et événements d'un individu */
    public function getFactsAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $xref = Validator::queryParams($request)->string('xref', '');
        $i    = Registry::individualFactory()->make($xref, $tree);

        if (!$i instanceof Individual || !$i->canShow()) {
            return response('<em>' . e(I18N::translate('Private record')) . '</em>');
        }

        $skip = ['NAME', 'SEX', 'CHAN', '_UID', 'RIN', 'RFN', 'AFN', 'REFN', 'FAMS', 'FAMC', 'OBJE', 'NOTE', 'SOUR', 'ASSO', '_TODO', 'SUBM'];
        $rows = [];

        $add = static function ($fact, string $extra = '') use (&$rows, $skip): void {
            $parts = explode(':', $fact->tag());
            if (in_array(end($parts), $skip, true) || !$fact->canShow()) {
                return;
            }
            $date  = $fact->date()->isOK() ? trim(strip_tags($fact->date()->display())) : '';
            $place = trim(strip_tags($fact->place()->shortName()));
            $value = trim((string) $fact->value());
            if ($value === 'Y' || str_starts_with($value, '@')) {
                $value = '';
            }
            $rows[] = '<tr><th class="pe-2 align-top text-nowrap">' . e(strip_tags($fact->label())) . '</th><td>'
                . e(implode(' · ', array_filter([$value, $extra, $date, $place]))) . '</td></tr>';
        };

        foreach ($i->facts([], true) as $fact) {
            $add($fact);
        }
        foreach ($i->spouseFamilies() as $family) {
            $spouse = $family->spouse($i);
            foreach ($family->facts(['MARR', 'DIV', 'ENGA'], true) as $fact) {
                $add($fact, $spouse instanceof Individual ? '∞ ' . self::plainName($spouse) : '');
            }
        }

        $html = '<div class="sa-pop-head">' . $i->displayImage(54, 70, 'crop', ['class' => 'float-end ms-2 rounded'])
            . '<a href="' . e($i->url()) . '" class="fw-bold">' . e(self::plainName($i)) . '</a>'
            . '<div class="text-muted">' . e(self::lifespan($i)) . '</div></div>'
            . ($rows === [] ? '<div class="text-muted">' . e(I18N::translate('No facts recorded.')) . '</div>' : '<table class="small mt-1">' . implode('', $rows) . '</table>');

        return response($html);
    }

    /**
     * Données de la visionneuse : chemins triés et individus.
     *
     * @param array<string,mixed> $entry
     *
     * @return array<string,mixed>|null
     */
    public function toileData(Individual $individual, array $entry): ?array
    {
        if ($entry['self']) {
            return null;
        }

        $tree  = $individual->tree();
        $graph = $this->graph($tree, false);

        // ordre : lignes directes, ancêtre commun, alliances (plus courtes), liens indirects
        $paths = [];
        foreach (['dir', 'col', 'des', 'all', 'ind'] as $g) {
            foreach (array_slice($entry['groups'][$g]['list'], 0, self::SIDE_LIST) as $b) {
                $paths[] = $b;
            }
        }

        // individus des chemins et conjoints-parents
        $xrefs  = [];
        $coPars = [];
        foreach ($paths as $pi => $b) {
            foreach ($b['path'] as $x) {
                $xrefs[$x] = true;
            }
            $co = [];
            foreach ($b['dirs'] as $k => $d) {
                $co[$k] = '';
                if ($d === 'u' || $d === 'd') {
                    [$child, $parent] = $d === 'u' ? [$b['path'][$k], $b['path'][$k + 1]] : [$b['path'][$k + 1], $b['path'][$k]];
                    $co[$k]           = $graph->coParent($child, $parent);
                    if ($co[$k] !== '') {
                        $xrefs[$co[$k]] = true;
                    }
                }
            }
            $coPars[$pi] = $co;
        }
        $xrefs = array_map('strval', array_keys($xrefs));
        $this->preloadIndividuals($tree, $xrefs);
        $nums = $this->numbers($tree, $entry['xref'], $xrefs, true);

        // conjoint sans numéro : « ∞ numéro du conjoint »
        $pairs = [];
        foreach ($paths as $pi => $b) {
            foreach ($b['dirs'] as $e => $d) {
                if ($d === 'm') {
                    $pairs[] = [$b['path'][$e], $b['path'][$e + 1]];
                } elseif ($coPars[$pi][$e] !== '') {
                    $pairs[] = [$d === 'u' ? $b['path'][$e + 1] : $b['path'][$e], $coPars[$pi][$e]];
                }
            }
        }
        foreach ($pairs as [$u, $v]) {
            foreach ([[$u, $v], [$v, $u]] as [$p, $q]) {
                if (($nums[$p] ?? '') === '' && ($nums[$q] ?? '') !== '' && !str_starts_with($nums[$q], '∞')) {
                    $nums[$p] = '∞ ' . explode(',', $nums[$q])[0];
                }
            }
        }

        $nodes  = [];
        $hidden = [];
        foreach ($xrefs as $x) {
            $i = Registry::individualFactory()->make($x, $tree);
            if (!$i instanceof Individual || !$i->canShow()) {
                // fiche privée : ni dates, ni image, ni armoiries ; position estimée d'après ses proches
                $hidden[$x] = true;
                $name       = self::plainName($i, $x);
                $nodes[$x]  = ['n' => $name, 'gn' => $name, 'sn' => '', 'l' => '', 'u' => '', 'm' => $nums[$x] ?? '', 'y' => null, 'e' => true,
                    'i' => '', 's' => 'U', 'd' => null, 'de' => true, 'lv' => false, 'ao' => '', 'ai' => '', 'ae' => false, 'al' => false, 'p' => true];
                continue;
            }
            $year      = $graph->yearOf($x);
            $nodes[$x] = [
                'n' => self::plainName($i, $x),
                'l' => self::lifespan($i),
                'u' => $i->url(),
                'm' => $nums[$x] ?? '',
                'y' => $year[0] ?? null,
                'e' => $year[1] ?? true,
                'i' => self::thumbnail($i),
                's' => self::sexOf($i),
            ] + self::nameParts($i) + $this->deathInfo($graph, $i, $x) + $this->armsInfo($tree, $graph, $x);
        }

        // années de mariage des couples dessinés (clé « a|b », a < b)
        $mar = [];
        foreach ($pairs as [$u, $v]) {
            $key = strcmp($u, $v) < 0 ? $u . '|' . $v : $v . '|' . $u;
            if (!array_key_exists($key, $mar)) {
                $mar[$key] = isset($hidden[$u]) || isset($hidden[$v]) ? null : $graph->marriageYear($u, $v);
            }
        }

        $out = [];
        foreach ($paths as $pi => $b) {
            $edges = [];
            foreach ($b['dirs'] as $k => $d) {
                $edges[] = [$d, $b['cls'][$k], $b['styles'][$k], $coPars[$pi][$k]];
            }
            $out[] = ['k' => $b['key'], 'n' => $b['path'], 'e' => $edges, 't' => $b['top'] ?? '', 'b' => $b['bottom'] ?? '', 'g' => $b['group'], 'd' => $b['dna']];
        }

        return [
            'paths' => $out,
            'nodes' => $nodes,
            'dna'   => $entry['dna'],
            'mar'   => $mar,
        ];
    }

    /**
     * Prénoms et nom de famille séparés (nom de naissance), pour les deux lignes des cartes.
     *
     * @return array{gn:string,sn:string}
     */
    public static function nameParts(Individual $i): array
    {
        $full = self::plainName($i);
        try {
            if (!$i->canShowName()) {
                return ['gn' => $full, 'sn' => ''];
            }
            $names = method_exists($i, 'getAllNames') ? $i->getAllNames() : [];
            $n     = $names[method_exists($i, 'getPrimaryName') ? $i->getPrimaryName() : 0] ?? $names[0] ?? [];
            $clean = static fn ($v): string => trim(str_replace(['@N.N.', '@P.N.'], '…', html_entity_decode(strip_tags((string) $v), ENT_QUOTES, 'UTF-8')));
            $sn    = $clean($n['surname'] ?? '');
            $gn    = $clean($n['givn'] ?? '');
            if ($sn === '' && $gn === '') {
                return ['gn' => $full, 'sn' => ''];
            }

            return ['gn' => $gn === '' ? '…' : $gn, 'sn' => $sn];
        } catch (Throwable $ex) {
            return ['gn' => $full, 'sn' => ''];
        }
    }

    /** Réglages de départ de la Toile (fixés par l'administrateur) */
    public function toileDefaults(): array
    {
        $d = json_decode($this->getPreference('toile', ''), true);

        return self::cleanToile(is_array($d) ? $d : []);
    }

    /**
     * Réglages de la Toile validés : hauteur de case (ans), durée de vie, années min/max,
     * années par cm, image (p portrait / a armoiries), transmission (m pères / f aussi les filles),
     * noms (e exacts / v variantes), rotation (0, 90, 180, 270), format du PDF (auto, A0P … A4L).
     *
     * @param array<string,mixed> $d
     *
     * @return array<string,mixed>
     */
    public static function cleanToile(array $d): array
    {
        $int = static fn ($v, int $min, int $max, ?int $def): ?int => is_numeric($v) ? max($min, min($max, (int) $v)) : $def;

        return [
            'by'   => $int($d['by'] ?? null, 1, 100, 10),
            'life' => !empty($d['life']),
            'ymin' => $int($d['ymin'] ?? null, 0, 3000, null),
            'ymax' => $int($d['ymax'] ?? null, 0, 3000, null),
            'ypc'  => is_numeric($d['ypc'] ?? null) ? max(0.5, min(200.0, (float) $d['ypc'])) : 10.0,
            'img'  => ($d['img'] ?? 'p') === 'a' ? 'a' : 'p',
            'at'   => ($d['at'] ?? 'm') === 'f' ? 'f' : 'm',
            'an'   => ($d['an'] ?? 'e') === 'v' ? 'v' : 'e',
            'rot'  => in_array((int) ($d['rot'] ?? 0), [0, 90, 180, 270], true) ? (int) ($d['rot'] ?? 0) : 0,
            'pdf'  => preg_match('/^A[0-4][PL]$/', (string) ($d['pdf'] ?? '')) ? (string) $d['pdf'] : 'auto',
        ];
    }

    /** 'M', 'F' ou 'U' */
    private static function sexOf(?Individual $i): string
    {
        try {
            $s = $i instanceof Individual && method_exists($i, 'sex') ? (string) $i->sex() : 'U';
        } catch (Throwable $ex) {
            $s = 'U';
        }

        return in_array($s, ['M', 'F'], true) ? $s : 'U';
    }

    /**
     * Décès : année connue, estimée (pointillés) ou personne vivante.
     *
     * @return array{d:int|null,de:bool,lv:bool}
     */
    private function deathInfo(TreeGraph $graph, ?Individual $i, string $x): array
    {
        if (isset($graph->dy[$x])) {
            return ['d' => $graph->dy[$x], 'de' => false, 'lv' => false];
        }
        try {
            if ($i instanceof Individual && $i->canShow() && method_exists($i, 'isDead') && !$i->isDead()) {
                return ['d' => null, 'de' => false, 'lv' => true];
            }
            if ($i instanceof Individual && method_exists($i, 'getEstimatedDeathDate')) {
                $jd = $i->getEstimatedDeathDate()->minimumJulianDay();
                if ($jd > 0) {
                    return ['d' => TreeGraph::jdYear($jd), 'de' => true, 'lv' => false];
                }
            }
        } catch (Throwable $ex) {
            // estimation impossible
        }
        $y = $graph->yearOf($x);

        return ['d' => $y === null ? null : $y[0] + 70, 'de' => true, 'lv' => false];
    }

    /**
     * Armoiries : propres (ao) ou du premier ascendant en ligne paternelle qui en a (ai),
     * avec ae / al = transmission possible en comparant les noms exacts / les variantes.
     *
     * @return array{ao:string,ai:string,ae:bool,al:bool}
     */
    private function armsInfo(Tree $tree, TreeGraph $graph, string $x): array
    {
        $self = $this->armsNode($tree, $x);
        $out  = ['ao' => $self['url'], 'ai' => '', 'ae' => false, 'al' => false];
        if ($self['url'] !== '' || $self['exact'] === '') {
            return $out;
        }

        $exact = $loose = true;
        $v     = $x;
        for ($depth = 0; $depth < 40; $depth++) {
            $father = $graph->snum[$v][0] ?? '';
            if ($father === '') {
                break;
            }
            $a      = $this->armsNode($tree, $father);
            $exact  = $exact && $a['exact'] === $self['exact'];
            $loose  = $loose && array_intersect($a['loose'], $self['loose']) !== [];
            if (!$loose) {
                break; // le nom a changé
            }
            if ($a['url'] !== '') {
                return ['ao' => '', 'ai' => $a['url'], 'ae' => $exact, 'al' => true];
            }
            $v = $father;
        }

        return $out;
    }

    /**
     * Nom de famille (exact et variantes) et armoiries d'un individu, mis en cache.
     *
     * @return array{exact:string,loose:array<int,string>,url:string}
     */
    private function armsNode(Tree $tree, string $x): array
    {
        $key = 'arms|' . $tree->id() . '|' . $x;
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }
        $out = ['exact' => '', 'loose' => [], 'url' => ''];
        try {
            $i = Registry::individualFactory()->make($x, $tree);
            if ($i instanceof Individual && $i->canShow()) {
                $names = method_exists($i, 'getAllNames') ? $i->getAllNames() : [];
                $surn  = (string) ($names[0]['surn'] ?? $names[0]['surname'] ?? '');
                $surn  = trim(html_entity_decode(strip_tags($surn), ENT_QUOTES, 'UTF-8'));
                if ($surn !== '' && $surn !== '@N.N.') {
                    $out['exact'] = mb_strtoupper($surn);
                    $out['loose'] = self::looseNames($surn);
                }
                $out['url'] = self::armsUrl($i);
            }
        } catch (Throwable $ex) {
            // fiche illisible : sans armoiries
        }

        return $this->memo[$key] = $out;
    }

    /**
     * Formes comparables d'un nom : sans accents ni casse ni séparateurs,
     * avec et sans particules (de, du, des, d', von, van, la, le…).
     *
     * @return array<int,string>
     */
    public static function looseNames(string $surname): array
    {
        $s = mb_strtolower($surname);
        if (class_exists('Normalizer')) {
            $s = preg_replace('/\p{Mn}+/u', '', (string) \Normalizer::normalize($s, \Normalizer::FORM_D));
        }
        $s      = (string) preg_replace('/[’`´]/u', "'", (string) $s);
        $joined = (string) preg_replace('/[^a-z0-9]+/', '', $s);
        $words  = preg_split("/[\s'\-]+/", trim($s)) ?: [];
        $words  = array_filter($words, static fn (string $w): bool => !in_array($w, ['de', 'du', 'des', 'd', 'von', 'van', 'der', 'den', 'la', 'le', 'les', 'di', 'da', 'del', 'della'], true));
        $bare   = (string) preg_replace('/[^a-z0-9]+/', '', implode('', $words));

        return array_values(array_unique(array_filter([$joined, $bare])));
    }

    /** URL de l'image d'armoiries (média de type « coat ») liée à la fiche, ou '' */
    public static function armsUrl(Individual $i): string
    {
        try {
            foreach ($i->facts(['OBJE']) as $fact) {
                $media = method_exists($fact, 'target') ? $fact->target() : null;
                if ($media === null || !method_exists($media, 'mediaFiles') || !$media->canShow()) {
                    continue;
                }
                foreach ($media->mediaFiles() as $file) {
                    if (strtolower((string) $file->type()) === 'coat' && $file->isImage()) {
                        return $file->imageUrl(100, 100, 'contain');
                    }
                }
            }
        } catch (Throwable $ex) {
            // pas d'armoiries lisibles
        }

        return '';
    }

    // ------------------------------------------------------------------
    // Données d'affichage
    // ------------------------------------------------------------------

    /**
     * @param array{xref:string,src:string,public:bool} $ref
     *
     * @return array<string,mixed>
     */
    private function entry(Individual $individual, array $ref, bool $principal): array
    {
        $tree  = $individual->tree();
        $xref  = $individual->xref();
        $cujus = $ref['xref'];
        $key   = $tree->id() . '|' . $cujus . '|' . $xref;

        if (isset($this->memo[$key])) {
            return ['principal' => $principal] + $this->memo[$key];
        }

        $row = DB::table(self::TABLE)
            ->where('tree_id', '=', $tree->id())
            ->where('cujus', '=', $cujus)
            ->where('xref', '=', $xref)
            ->first();

        $empty  = ['list' => [], 'more' => false];
        $groups = ['dir' => $empty, 'col' => $empty, 'des' => $empty, 'ind' => $empty, 'all' => $empty];
        $data   = null;
        $graph  = $this->graph($tree, false);

        if ($row !== null) {
            $data = [
                'num'  => (string) $row->num,
                'alt'  => $row->alt === '' ? [] : explode(',', (string) $row->alt),
                'path' => $row->path === '' ? [] : explode(',', (string) $row->path),
                'dir'  => (float) $row->br_dir,
                'col'  => (float) $row->br_col,
                'ind'  => (float) $row->br_ind,
            ];
            if ($cujus !== $xref) {
                $groups = $graph->branches($xref, $cujus, $this->upCounts($tree, $cujus), 60) + ['des' => $empty, 'all' => $empty];
            }
        }

        if ($cujus !== $xref) {
            $groups['all'] = $this->allianceGroup($tree, $graph, $xref, $cujus);
            $groups['des'] = $graph->commonDescendants($xref, $cujus, self::SIDE_LIST);
        }

        $groups = $this->normalizeGroups($graph, $groups, $cujus, $xref);

        // Ascendant ou descendant direct : uniquement les lignes directes
        $direct = $data !== null && $data['dir'] > 0;
        if ($direct) {
            $groups['col'] = $groups['des'] = $groups['ind'] = $groups['all'] = $empty;
        } elseif ($groups['col']['list'] !== []) {
            // alliances seulement si plus courtes que le meilleur lien par ancêtre commun
            $best          = min(array_column($groups['col']['list'], 'len'));
            $groups['all'] = [
                'list' => array_values(array_filter($groups['all']['list'], static fn (array $b): bool => $b['len'] < $best)),
                'more' => false,
            ];
        }

        $dnaTotal = 0.0;
        foreach ($groups as $group) {
            foreach ($group['list'] as $b) {
                $dnaTotal += $b['dna'];
            }
        }

        $this->memo[$key] = [
            'direct' => $direct,
            'dna'    => $dnaTotal,
            'xref'   => $cujus,
            'src'    => $ref['src'],
            'public' => $ref['public'],
            'self'   => $cujus === $xref,
            'row'    => $data,
            'groups' => $groups,
            'reg'    => $this->registry($tree)[$cujus] ?? null,
        ];

        return ['principal' => $principal] + $this->memo[$key];
    }

    /**
     * Numéros (relatifs au cujus) d'une liste d'individus.
     *
     * @param array<int,string> $xrefs
     *
     * @return array<string,string>
     */
    private function numbers(Tree $tree, string $cujus, array $xrefs, bool $withAlt = false): array
    {
        $out = [];
        foreach (array_chunk($xrefs, 1000) as $chunk) {
            foreach (DB::table(self::TABLE)->where('tree_id', '=', $tree->id())->where('cujus', '=', $cujus)->whereIn('xref', $chunk)->select(['xref', 'num', 'alt'])->get() as $r) {
                $out[(string) $r->xref] = (string) $r->num . ($withAlt && $r->alt !== '' ? ', ' . str_replace(',', ', ', (string) $r->alt) : '');
            }
        }

        return $out;
    }

    /** Lien vers le graphique de parenté entre deux individus. */
    public function relationshipUrl(Individual $a, Individual $b): ?string
    {
        static $module = false;

        try {
            if ($module === false) {
                $module = Registry::container()->get(ModuleService::class)
                    ->findByComponent(ModuleChartInterface::class, $a->tree(), Auth::user())
                    ->first(static fn ($m): bool => $m instanceof RelationshipsChartModule);
            }

            return $module instanceof RelationshipsChartModule
                ? $module->chartUrl($a, ['xref2' => $b->xref(), 'ancestors' => '1', 'recursion' => '0'])
                : null;
        } catch (Throwable $ex) {
            return null;
        }
    }

    /** URL de la miniature du portrait principal, ou '' */
    public static function thumbnail(?Individual $i): string
    {
        try {
            $file = $i instanceof Individual && $i->canShow() ? $i->findHighlightedMediaFile() : null;

            return $file !== null && $file->isImage() ? $file->imageUrl(80, 100, 'crop') : '';
        } catch (Throwable $ex) {
            return '';
        }
    }

    /** « (1920–1990) » ou '' */
    public static function lifespan(?Individual $i): string
    {
        if (!$i instanceof Individual || !$i->canShow()) {
            return '';
        }
        $s = trim(html_entity_decode(strip_tags($i->lifespan()), ENT_QUOTES, 'UTF-8'));

        return $s === '' || $s === '–' ? '' : '(' . $s . ')';
    }

    /** Nom en texte brut */
    public static function plainName(?Individual $i, string $xref = ''): string
    {
        if (!$i instanceof Individual) {
            return $xref;
        }
        if (!$i->canShowName()) {
            return I18N::translate('Private');
        }

        return trim(html_entity_decode(strip_tags($i->fullName()), ENT_QUOTES, 'UTF-8'));
    }

    // ------------------------------------------------------------------
    // Rôles et listes
    // ------------------------------------------------------------------

    /** manager (administrateur ou gestionnaire), member, visitor */
    private function role(Tree $tree): string
    {
        if (Auth::isManager($tree)) {
            return 'manager';
        }

        return Auth::check() ? 'member' : 'visitor';
    }

    /** @return array<int,array{x:string,p:bool}> liste du site */
    private function siteList(Tree $tree): array
    {
        $json = $this->getPreference('site_' . $tree->id(), '');

        if ($json === '') {
            // reprise de la liste de la version 2 (publique)
            $old  = json_decode($this->getPreference('cujus_' . $tree->id(), '[]'), true);
            $list = [];
            foreach (is_array($old) ? $old : [] as $x) {
                if (is_string($x)) {
                    $list[] = ['x' => $x, 'p' => true];
                }
            }
            $this->saveSiteList($tree, $list);

            return $list;
        }

        $list = json_decode($json, true);

        return is_array($list) ? array_values(array_filter($list, static fn ($e): bool => is_array($e) && is_string($e['x'] ?? null))) : [];
    }

    /** @param array<int,array{x:string,p:bool}> $list */
    private function saveSiteList(Tree $tree, array $list): void
    {
        $this->setPreference('site_' . $tree->id(), json_encode(array_values($list)));
    }

    /** @return array<int,string> individus personnels (membre : 3, visiteur : 1) */
    private function personalList(Tree $tree): array
    {
        $role = $this->role($tree);

        if ($role === 'member') {
            $list = json_decode(Auth::user()->getPreference(self::COOKIE . $tree->id(), '[]'), true);

            return is_array($list) ? array_slice(array_values(array_filter($list, 'is_string')), 0, self::MAX_PERSO) : [];
        }

        if ($role === 'visitor') {
            $x = (string) ($_COOKIE[self::COOKIE . $tree->id()] ?? '');

            return self::isXref($x) ? [$x] : [];
        }

        return [];
    }

    /** @param array<int,string> $list */
    private function savePersonalList(Tree $tree, array $list): void
    {
        Auth::user()->setPreference(self::COOKIE . $tree->id(), json_encode(array_values(array_slice($list, 0, self::MAX_PERSO))));
    }

    /**
     * Individus de référence visibles, dans l'ordre (personnels d'abord).
     *
     * @return array<int,array{xref:string,src:string,public:bool}>
     */
    private function visibleRefs(Tree $tree): array
    {
        $role = $this->role($tree);
        $refs = [];
        $seen = [];

        foreach ($this->personalList($tree) as $x) {
            if (!isset($seen[$x])) {
                $seen[$x] = true;
                $refs[]   = ['xref' => $x, 'src' => 'me', 'public' => false];
            }
        }
        foreach ($this->siteList($tree) as $e) {
            if (($role === 'manager' || !empty($e['p'])) && !isset($seen[$e['x']])) {
                $seen[$e['x']] = true;
                $refs[]        = ['xref' => $e['x'], 'src' => 'site', 'public' => !empty($e['p'])];
            }
        }

        // un visiteur ou un membre ne voit pas les fiches qui lui sont cachées
        return array_values(array_filter($refs, static function (array $r) use ($tree): bool {
            $i = Registry::individualFactory()->make($r['xref'], $tree);

            return $i === null || $i->canShow();
        }));
    }

    // ------------------------------------------------------------------
    // Actions POST /module/_aboville-sosa_/…
    // ------------------------------------------------------------------

    /** « + » / « ⇄ » : ajouter l'individu de la fiche */
    public function postAddAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $xref = $this->xrefParam($request, 'xref');
        $back = $this->backUrl($request, $tree);
        $role = $this->role($tree);

        $individual = Registry::individualFactory()->make($xref, $tree);
        if (!$individual instanceof Individual || !$individual->canShow()) {
            throw new HttpAccessDeniedException();
        }

        $response = redirect($back);

        if ($role === 'manager') {
            $list = $this->siteList($tree);
            if (!in_array($xref, array_column($list, 'x'), true)) {
                $list[] = ['x' => $xref, 'p' => false];
                $this->saveSiteList($tree, $list);
            }
        } elseif ($role === 'member') {
            $list = array_values(array_diff($this->personalList($tree), [$xref]));
            if (count($list) >= self::MAX_PERSO) {
                $list[self::MAX_PERSO - 1] = $xref; // ⇄ remplace le dernier
            } else {
                $list[] = $xref;
            }
            $this->savePersonalList($tree, $list);
        } else {
            $response = $response->withAddedHeader('Set-Cookie', $this->cookie($tree, $xref));
        }

        $this->ensureComputed($tree, [$xref], true);

        return $response;
    }

    public function postRemoveAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree     = Validator::attributes($request)->tree();
        $xref     = $this->xrefParam($request, 'xref');
        $list     = Validator::parsedBody($request)->string('list', 'me');
        $response = redirect($this->backUrl($request, $tree));

        if ($list === 'site') {
            $this->requireManager($tree);
            $this->saveSiteList($tree, array_values(array_filter($this->siteList($tree), static fn (array $e): bool => $e['x'] !== $xref)));
        } elseif ($this->role($tree) === 'member') {
            $this->savePersonalList($tree, array_diff($this->personalList($tree), [$xref]));
        } elseif ($this->role($tree) === 'visitor') {
            $response = $response->withAddedHeader('Set-Cookie', $this->cookie($tree, ''));
            if ($this->isAjax($request)) {
                return $this->json(['ok' => true])->withAddedHeader('Set-Cookie', $this->cookie($tree, ''));
            }
        }

        return $this->isAjax($request) ? $this->json(['ok' => true]) : $response;
    }

    public function postReorderAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree  = Validator::attributes($request)->tree();
        $list  = Validator::parsedBody($request)->string('list', 'me');
        $order = array_values(array_filter(explode(',', Validator::parsedBody($request)->string('order', '')), [self::class, 'isXref']));

        if ($list === 'site') {
            $this->requireManager($tree);
            $byX = [];
            foreach ($this->siteList($tree) as $e) {
                $byX[$e['x']] = $e;
            }
            $new = [];
            foreach ($order as $x) {
                if (isset($byX[$x])) {
                    $new[] = $byX[$x];
                    unset($byX[$x]);
                }
            }
            $this->saveSiteList($tree, array_merge($new, array_values($byX)));
        } elseif ($this->role($tree) === 'member') {
            $old = $this->personalList($tree);
            $new = array_values(array_intersect($order, $old));
            $this->savePersonalList($tree, array_merge($new, array_diff($old, $new)));
        }

        return $this->isAjax($request) ? $this->json(['ok' => true]) : redirect($this->backUrl($request, $tree));
    }

    /** 👪 : visible ou non par le public */
    public function postPublicAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $this->requireManager($tree);
        $xref = $this->xrefParam($request, 'xref');

        $list  = $this->siteList($tree);
        $state = false;
        foreach ($list as $k => $e) {
            if ($e['x'] === $xref) {
                $list[$k]['p'] = $state = empty($e['p']);
            }
        }
        $this->saveSiteList($tree, $list);

        return $this->isAjax($request) ? $this->json(['ok' => true, 'public' => $state]) : redirect($this->backUrl($request, $tree));
    }

    /** Efface les données calculées (numéros, cache du graphe) ; les listes de références restent. */
    public function postPurgeAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $this->requireManager($tree);

        DB::table(self::TABLE)->where('tree_id', '=', $tree->id())->delete();
        $this->saveRegistry($tree, []);
        $this->setPreference('last_' . $tree->id(), '');
        try {
            $fs = Registry::filesystem()->data();
            if ($fs->fileExists(self::DATA_FOLDER . 'graph_' . $tree->id() . '.json')) {
                $fs->delete(self::DATA_FOLDER . 'graph_' . $tree->id() . '.json');
            }
        } catch (Throwable $ex) {
            // cache déjà absent
        }
        unset($this->graphs[$tree->id()]);
        $this->memo = [];
        FlashMessages::addMessage(I18N::translate('Calculated data deleted. It will be recalculated when needed.'), 'success');

        return redirect($this->backUrl($request, $tree));
    }

    /** Réglages de départ de la Toile (administrateur) */
    public function postToileDefaultsAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $this->requireManager($tree);
        $d = json_decode(Validator::parsedBody($request)->string('settings', '{}'), true);
        $d = self::cleanToile(is_array($d) ? $d : []);
        $this->setPreference('toile', json_encode($d));

        return $this->json(['ok' => true, 'defaults' => $d]);
    }

    private function isAjax(ServerRequestInterface $request): bool
    {
        return Validator::parsedBody($request)->string('ajax', '') === '1';
    }

    /** @param array<string,mixed> $data */
    private function json(array $data): ResponseInterface
    {
        return response((string) json_encode($data), 200, ['content-type' => 'application/json']);
    }

    /** Réglage des liens spéciaux */
    public function postTreatAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $this->requireManager($tree);

        $treat = [];
        foreach (['a', 'u', 'x'] as $k) {
            $v         = Validator::parsedBody($request)->string($k, 'i');
            $treat[$k] = in_array($v, ['n', 'i', 'x'], true) ? $v : 'i';
        }
        $this->setPreference('treat', json_encode($treat));
        $this->stamps = [];

        $this->recalculateAll($tree);
        FlashMessages::addMessage(I18N::translate('Numbering recalculated.'), 'success');

        return redirect($this->backUrl($request, $tree));
    }

    /** ↻ */
    public function postRefreshAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $this->requireManager($tree);

        $this->recalculateAll($tree);
        FlashMessages::addMessage(I18N::translate('Numbering recalculated.'), 'success');

        return redirect($this->backUrl($request, $tree));
    }

    private function requireManager(Tree $tree): void
    {
        if (!Auth::isManager($tree)) {
            throw new HttpAccessDeniedException();
        }
    }

    private function xrefParam(ServerRequestInterface $request, string $name): string
    {
        $x = Validator::parsedBody($request)->string($name, '');
        if (!self::isXref($x)) {
            throw new HttpAccessDeniedException();
        }

        return $x;
    }

    private function backUrl(ServerRequestInterface $request, Tree $tree): string
    {
        $back = Validator::parsedBody($request)->string('back', '');
        $i    = self::isXref($back) ? Registry::individualFactory()->make($back, $tree) : null;

        return $i instanceof Individual ? $i->url() : route('tree-page', ['tree' => $tree->name()]);
    }

    public static function isXref(mixed $x): bool
    {
        return is_string($x) && preg_match('/^[A-Za-z0-9:_.-]{1,20}$/', $x) === 1;
    }

    private function cookie(Tree $tree, string $xref): string
    {
        $age = $xref === '' ? 0 : self::KEEP_DAYS * self::DAY;

        return self::COOKIE . $tree->id() . '=' . rawurlencode($xref) . '; Max-Age=' . $age . '; Path=/; SameSite=Lax; HttpOnly';
    }

    // ------------------------------------------------------------------
    // Calcul, registre et recalcul automatique
    // ------------------------------------------------------------------

    /** @return array<string,string> réglage des liens spéciaux */
    public function treatment(): array
    {
        $t = json_decode($this->getPreference('treat', ''), true);

        return is_array($t) ? $t + ['a' => 'i', 'u' => 'i', 'x' => 'i'] : ['a' => 'i', 'u' => 'i', 'x' => 'i'];
    }

    /** @return array<string,array<string,mixed>> cujus calculés */
    private function registry(Tree $tree): array
    {
        $r = json_decode($this->getPreference('reg_' . $tree->id(), '{}'), true);

        return is_array($r) ? $r : [];
    }

    /** @param array<string,array<string,mixed>> $reg */
    private function saveRegistry(Tree $tree, array $reg): void
    {
        $this->setPreference('reg_' . $tree->id(), json_encode($reg));
    }

    /**
     * Calcule les cujus qui ne l'ont jamais été et note leur consultation.
     *
     * @param array<int,string> $xrefs
     */
    private function ensureComputed(Tree $tree, array $xrefs, bool $touch = false): void
    {
        $reg     = $this->registry($tree);
        $changed = false;

        foreach (array_unique($xrefs) as $x) {
            if (!isset($reg[$x])) {
                $this->compute($tree, $x);
                $reg     = $this->registry($tree);
                $changed = true;
            }
            if (($touch || $this->role($tree) === 'visitor') && (time() - (int) ($reg[$x]['used'] ?? 0)) > self::DAY) {
                $reg[$x]['used'] = time();
                $changed         = true;
            }
        }

        if ($changed) {
            $this->saveRegistry($tree, $reg);
        }
    }

    private function compute(Tree $tree, string $cujus): void
    {
        @set_time_limit(600);

        $graph = $this->graph($tree, false);
        $rows  = Numbering::compute($graph, $cujus);

        DB::table(self::TABLE)->where('tree_id', '=', $tree->id())->where('cujus', '=', $cujus)->delete();

        $batch = [];
        $nbAnc = 0;
        foreach ($rows as $xref => $r) {
            if (str_contains($r['num'], '-') === false && $r['num'] !== '') {
                $nbAnc++;
            }
            $batch[] = [
                'tree_id' => $tree->id(),
                'cujus'   => $cujus,
                'xref'    => $xref,
                'num'     => substr($r['num'], 0, 255),
                'alt'     => substr(implode(',', $r['alt']), 0, 512),
                'path'    => implode(',', $r['path']),
                'up'      => $r['up'],
                'br_dir'  => $r['dir'],
                'br_col'  => $r['col'],
                'br_ind'  => $r['ind'],
            ];
            if (count($batch) === 500) {
                DB::table(self::TABLE)->insert($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            DB::table(self::TABLE)->insert($batch);
        }

        $reg         = $this->registry($tree);
        $reg[$cujus] = [
            't'    => time(),
            's'    => $graph->stamp,
            'used' => (int) ($reg[$cujus]['used'] ?? time()),
            'na'   => max(0, $nbAnc - 1),
            'nr'   => max(0, count($rows) - 1),
        ];
        $this->saveRegistry($tree, $reg);
        $this->memo = [];
    }

    /** Cujus encore utilisés : liste du site, listes des membres, visiteurs récents. @return array<int,string> */
    private function cujusInUse(Tree $tree): array
    {
        $use = array_column($this->siteList($tree), 'x');

        foreach (DB::table('user_setting')->where('setting_name', '=', self::COOKIE . $tree->id())->pluck('setting_value') as $json) {
            $list = json_decode((string) $json, true);
            foreach (is_array($list) ? $list : [] as $x) {
                if (self::isXref($x)) {
                    $use[] = $x;
                }
            }
        }

        foreach ($this->registry($tree) as $x => $r) {
            if (time() - (int) ($r['used'] ?? 0) < self::KEEP_DAYS * self::DAY) {
                $use[] = (string) $x;
            }
        }

        return array_values(array_unique($use));
    }

    /** Recalcule tous les cujus utilisés et efface les autres. */
    private function recalculateAll(Tree $tree): void
    {
        @set_time_limit(1800);

        $this->graph($tree, true);
        $use = $this->cujusInUse($tree);

        $reg = $this->registry($tree);
        foreach (array_keys($reg) as $x) {
            if (!in_array((string) $x, $use, true)) {
                DB::table(self::TABLE)->where('tree_id', '=', $tree->id())->where('cujus', '=', (string) $x)->delete();
                unset($reg[$x]);
            }
        }
        $this->saveRegistry($tree, $reg);

        foreach ($use as $x) {
            $this->compute($tree, $x);
        }

        $this->setPreference('last_' . $tree->id(), (string) time());
    }

    /**
     * Une fois par 24 h, si l'arbre a changé : recalcul après l'envoi de la
     * page (le visiteur n'attend pas).
     */
    private function scheduleDailyRecalculation(Tree $tree): void
    {
        $last = (int) $this->getPreference('last_' . $tree->id(), '0');
        if (time() - $last < self::DAY) {
            return;
        }
        $this->setPreference('last_' . $tree->id(), (string) time()); // verrou

        $stamp = $this->treeStamp($tree);
        $stale = false;
        foreach ($this->registry($tree) as $r) {
            if (($r['s'] ?? '') !== $stamp) {
                $stale = true;
                break;
            }
        }
        if (!$stale) {
            return;
        }

        register_shutdown_function(function () use ($tree): void {
            ignore_user_abort(true);
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            try {
                $this->recalculateAll($tree);
            } catch (Throwable $ex) {
                // réessai dans 24 h
            }
        });
    }

    /** Date du dernier calcul, pour la mention en bas du bloc */
    private function lastCalculation(Tree $tree): ?int
    {
        $times = array_column($this->registry($tree), 't');

        return $times === [] ? null : (int) max($times);
    }

    // ------------------------------------------------------------------
    // Graphe et base de données
    // ------------------------------------------------------------------

    private function graph(Tree $tree, bool $force): TreeGraph
    {
        $id    = $tree->id();
        $stamp = $this->treeStamp($tree);

        if (!$force && isset($this->graphs[$id]) && $this->graphs[$id]->stamp === $stamp) {
            return $this->graphs[$id];
        }

        $fs   = Registry::filesystem()->data();
        $path = self::DATA_FOLDER . 'graph_' . $id . '.json';

        if (!$force && $fs->fileExists($path)) {
            $data  = json_decode($fs->read($path), true);
            $graph = is_array($data) ? TreeGraph::fromArray($data) : null;
            if ($graph !== null && $graph->stamp === $stamp) {
                return $this->graphs[$id] = $graph;
            }
        }

        $families = DB::table('families')->where('f_file', '=', $id)->orderBy('f_id')
            ->select(['f_id', 'f_husb', 'f_wife', 'f_gedcom'])->get();

        $births = DB::table('dates')->where('d_file', '=', $id)
            ->whereIn('d_fact', ['BIRT', 'CHR', 'BAPM'])->where('d_julianday1', '>', 0)
            ->groupBy(['d_gid'])->select(['d_gid'])->selectRaw('MIN(d_julianday1) AS jd')->get();

        $pedis = DB::table('individuals')->where('i_file', '=', $id)
            ->where('i_gedcom', 'LIKE', '%2 PEDI %')->select(['i_id', 'i_gedcom'])->get();

        $sexes = DB::table('individuals')->where('i_file', '=', $id)
            ->where(static function ($q): void {
                $q->where('i_gedcom', 'LIKE', '%1 SEX U%')->orWhere('i_gedcom', 'LIKE', '%1 SEX X%');
            })->select(['i_id', 'i_gedcom'])->get();

        $events = DB::table('dates')->where('d_file', '=', $id)
            ->whereIn('d_fact', ['DEAT', 'BURI', 'CREM', 'MARR'])->where('d_julianday1', '>', 0)
            ->groupBy(['d_gid', 'd_fact'])->select(['d_gid', 'd_fact'])->selectRaw('MIN(d_julianday1) AS jd')->get();

        $graph = TreeGraph::fromRows($families, $births, $pedis, $sexes, $this->treatment(), $stamp, $events);
        $fs->write($path, json_encode($graph->toArray()));

        return $this->graphs[$id] = $graph;
    }

    /** Empreinte : dernière modification, effectifs et réglage des liens spéciaux */
    private function treeStamp(Tree $tree): string
    {
        $id = $tree->id();

        if (!isset($this->stamps[$id])) {
            $last = DB::table('change')->where('gedcom_id', '=', $id)->where('status', '=', 'accepted')->max('change_time');
            $ni   = DB::table('individuals')->where('i_file', '=', $id)->count();
            $nf   = DB::table('families')->where('f_file', '=', $id)->count();

            $this->stamps[$id] = $last . '|' . $ni . '|' . $nf . '|' . md5(json_encode($this->treatment()));
        }

        return $this->stamps[$id];
    }

    /**
     * Nombre de chemins ascendants cujus → individu, pour tous les ascendants
     * du cujus (nécessaire pour redescendre d'un ancêtre commun vers le cujus).
     *
     * @return array<string,float>
     */
    private function upCounts(Tree $tree, string $cujus): array
    {
        $key = 'up|' . $tree->id() . '|' . $cujus;
        if (!isset($this->memo[$key])) {
            $up = [];
            foreach (DB::table(self::TABLE)->where('tree_id', '=', $tree->id())->where('cujus', '=', $cujus)
                ->where('up', '>', 0)->select(['xref', 'up'])->get() as $row) {
                $up[(string) $row->xref] = (float) $row->up;
            }
            $this->memo[$key] = $up;
        }

        return $this->memo[$key];
    }

    /**
     * Chemins par alliance entre la fiche et le cujus.
     *
     * @return array{list:array<int,array<string,mixed>>,more:bool}
     */
    private function allianceGroup(Tree $tree, TreeGraph $graph, string $xref, string $cujus): array
    {
        $kb = 'bx|' . $tree->id() . '|' . $xref;
        $bx = $this->memo[$kb] ??= $graph->bloodPaths($xref);

        $spouses = [];
        foreach ($bx as $a => $_) {
            foreach ($graph->spousesOf((string) $a) as $s) {
                $spouses[$s] = true;
            }
        }

        $relC = [];
        foreach (array_chunk(array_map('strval', array_keys($spouses + $bx)), 1000) as $chunk) {
            foreach (DB::table(self::TABLE)->where('tree_id', '=', $tree->id())->where('cujus', '=', $cujus)
                ->whereIn('xref', $chunk)->where('path', '<>', '')->select(['xref', 'path'])->get() as $row) {
                $relC[(string) $row->xref] = explode(',', (string) $row->path);
            }
        }

        return $graph->alliances($bx, $relC, self::MAX_ALLIANCES);
    }

    /**
     * Uniformise les branches : chemin cujus … fiche, sens et style des pas,
     * longueur, rang de préférence et clé.
     *
     * Rang : 0 ligne directe, 1 ancêtre commun, 2 alliance, 3 lien indirect,
     * 4 passage par une fiche de sexe inconnu ou autre.
     *
     * @param array<string,array{list:array<int,array<string,mixed>>,more:bool}> $groups
     *
     * @return array<string,array{list:array<int,array<string,mixed>>,more:bool}>
     */
    private function normalizeGroups(TreeGraph $graph, array $groups, string $cujus, string $xref): array
    {
        foreach ($groups as $g => $group) {
            $list = [];
            foreach ($group['list'] as $b) {
                if ($g === 'all') {
                    $path   = $b['nodes'];
                    $dirs   = array_column($b['edges'], 0);
                    $cls    = array_column($b['edges'], 1);
                    $styles = array_column($b['edges'], 2);
                    $rank   = 2;
                    $mi     = array_search('m', $dirs, true);
                    $couple = $mi === false ? [] : [$path[$mi], $path[$mi + 1]];
                } elseif ($g === 'des') {
                    // cujus ↓ … ↓ descendant commun ↑ … ↑ fiche
                    $path   = $b['path'];
                    $dirs   = array_merge(array_fill(0, $b['down'], 'd'), array_fill(0, $b['up'], 'u'));
                    $cls    = array_fill(0, count($dirs), 0);
                    $styles = array_fill(0, count($dirs), 'main');
                    $rank   = 1;
                    $couple = [];
                } else {
                    $path   = $b['path'];
                    $cls    = $b['cls'];
                    $dirs   = [];
                    for ($i = 0; $i < count($path) - 1; $i++) {
                        $dirs[] = $i < $b['up'] ? 'u' : 'd';
                    }
                    $styles = array_fill(0, count($dirs), 'main');
                    $rank   = $b['up'] === 0 || $b['down'] === 0 ? 0 : 1;
                    $couple = [];
                }
                if (in_array(1, $cls, true)) {
                    $rank = max($rank, 3);
                }
                foreach (array_slice($path, 1, -1) as $x) {
                    if (isset($graph->sx[$x])) {
                        $rank = 4;
                    }
                }
                $list[] = array_merge($b, [
                    'dna'    => $g === 'all' || $g === 'des' ? 0.0 : $this->dna($graph, $path, $b['up'], $b['fam'] ?? null),
                    'path'   => $path,
                    'cls'    => $cls,
                    'dirs'   => $dirs,
                    'styles' => $styles,
                    'top'    => $b['top'] ?? null,
                    'bottom' => $b['bottom'] ?? null,
                    'up'     => $b['up'] ?? 0,
                    'down'   => $b['down'] ?? 0,
                    'couple' => $couple,
                    'group'  => $g,
                    'len'    => count($path) - 1,
                    'rank'   => $rank,
                    'key'    => $g . ':' . implode(',', $path),
                ]);
            }
            usort($list, static fn (array $a, array $b): int => [$a['len'], $a['rank']] <=> [$b['len'], $b['rank']]);
            $groups[$g] = ['list' => $list, 'more' => $group['more']];
        }

        return $groups;
    }

    /**
     * Part d'ADN commun attendue (moyenne théorique) pour un chemin
     * cujus … fiche montant de $up pas puis redescendant.
     * 0 si un lien n'est pas génétique (adoption, fiche de sexe inconnu ou autre).
     *
     * @param array<int,string> $path
     */
    private function dna(TreeGraph $graph, array $path, int $up, ?string $fam): float
    {
        $len = count($path) - 1;
        for ($i = 0; $i < $len; $i++) {
            [$child, $parent] = $i < $up ? [$path[$i], $path[$i + 1]] : [$path[$i + 1], $path[$i]];
            if (!$graph->isGenetic($child, $parent)) {
                return 0.0;
            }
        }

        $value = 0.5 ** $len;

        // ancêtres communs en couple : les deux transmettent
        if ($fam !== null && $up > 0 && $up < $len) {
            [$h, $w] = $graph->fam[$fam] ?? ['', ''];
            $other   = $path[$up] === $h ? $w : $h;
            if ($other !== '' && $graph->isGenetic($path[$up - 1], $other) && $graph->isGenetic($path[$up + 1], $other)) {
                $value *= 2;
            }
        }

        return $value;
    }

    /** @param array<int,string> $xrefs */
    private function preloadIndividuals(Tree $tree, array $xrefs): void
    {
        foreach (array_chunk(array_values(array_unique(array_filter($xrefs))), 1000) as $chunk) {
            $rows = DB::table('individuals')->where('i_file', '=', $tree->id())->whereIn('i_id', $chunk)
                ->select(['i_id', 'i_gedcom'])->get();
            foreach ($rows as $row) {
                Registry::individualFactory()->make((string) $row->i_id, $tree, (string) $row->i_gedcom);
            }
        }
    }
}

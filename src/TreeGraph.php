<?php

declare(strict_types=1);

namespace AbovilleSosa;

/**
 * Graphe de filiation d'un arbre webtrees.
 *
 * Chaque lien parent → enfant a une classe :
 *   0 = normal (filiation ordinaire, utilisée pour la numérotation)
 *   1 = indirect (adoption, fiche sans sexe… selon le réglage)
 * Les liens « ignorés » ne sont pas chargés.
 *
 * Catégories de liens spéciaux (réglables) :
 *   a = adoption / placement (PEDI adopted, foster, sealing)
 *   u = l'une des deux fiches a le sexe inconnu (1 SEX U)
 *   x = l'une des deux fiches a le sexe autre (1 SEX X)
 */
final class TreeGraph
{
    public const VERSION   = 5;
    public const MAX_DEPTH = 80;

    /** @var array<string,array{0:string,1:string}> famille => [mari, épouse] */
    public array $fam = [];

    /** @var array<string,array<int,array{0:string,1:int,2:string}>> enfant => [[parent, classe, famille]…] */
    public array $par = [];

    /** @var array<string,array<int,array{0:string,1:int}>> parent => [[enfant, classe]…] par ordre de naissance */
    public array $kids = [];

    /** @var array<string,array{0:string,1:string}> enfant => [père, mère] pour la numérotation Sosa */
    public array $snum = [];

    /** @var array<string,array<int,array{0:string,1:string,2:int}>> individu => [[conjoint, famille, classe]…] */
    public array $sp = [];

    /** @var array<string,string> individu => 'u' | 'x' (sexe inconnu / autre, déclaré) */
    public array $sx = [];

    /** @var array<string,int> année de naissance (ou baptême) */
    public array $by = [];

    /** @var array<string,int> année de décès (ou inhumation) */
    public array $dy = [];

    /** @var array<string,int> famille => année de mariage */
    public array $my = [];

    public string $stamp = '';

    /**
     * @param iterable<object>     $families {f_id, f_husb, f_wife, f_gedcom}
     * @param iterable<object>     $births   {d_gid, jd}
     * @param iterable<object>     $pedis    {i_id, i_gedcom}
     * @param iterable<object>     $sexes    {i_id, i_gedcom}
     * @param array<string,string> $treat    ['a'|'u'|'x' => 'n'|'i'|'x']
     */
    public static function fromRows(iterable $families, iterable $births, iterable $pedis, iterable $sexes, array $treat, string $stamp, iterable $events = []): self
    {
        $g        = new self();
        $g->stamp = $stamp;

        $nonBirth = [];
        foreach ($pedis as $row) {
            if (preg_match_all('/^1 FAMC @([^@]+)@[ \t]*\n(?:[2-9] .*\n)*?2 PEDI (?:adopted|foster|sealing)/mi', $row->i_gedcom . "\n", $m)) {
                foreach ($m[1] as $f) {
                    $nonBirth[$row->i_id . '|' . $f] = true;
                }
            }
        }

        $sex = [];
        foreach ($sexes as $row) {
            if (preg_match('/^1 SEX ([UX])\b/m', (string) $row->i_gedcom, $m)) {
                $sex[(string) $row->i_id] = strtolower($m[1]);
            }
        }

        $birth = [];
        foreach ($births as $row) {
            $birth[(string) $row->d_gid] = (int) $row->jd;
            $g->by[(string) $row->d_gid] = self::jdYear((int) $row->jd);
        }
        foreach ($events as $row) {
            $y = self::jdYear((int) $row->jd);
            if (in_array($row->d_fact, ['DEAT', 'BURI', 'CREM'], true)) {
                $g->dy[(string) $row->d_gid] = min($g->dy[(string) $row->d_gid] ?? $y, $y);
            } elseif ($row->d_fact === 'MARR') {
                $g->my[(string) $row->d_gid] = min($g->my[(string) $row->d_gid] ?? $y, $y);
            }
        }

        $edges = [];   // enfant => [[parent, classe, famille, nonBirth]]
        $raw   = [];   // parent => [enfant => classe] (ordre d'insertion)
        foreach ($families as $row) {
            $f          = (string) $row->f_id;
            $g->fam[$f] = [(string) ($row->f_husb ?? ''), (string) ($row->f_wife ?? '')];

            // lien de couple
            [$h, $w] = $g->fam[$f];
            if ($h !== '' && $w !== '' && $h !== $w) {
                $mcls = 0;
                foreach (['u', 'x'] as $s) {
                    if (($sex[$h] ?? '') === $s || ($sex[$w] ?? '') === $s) {
                        $t = $treat[$s] ?? 'i';
                        if ($t === 'x') {
                            $mcls = -1;
                        } elseif ($t === 'i' && $mcls === 0) {
                            $mcls = 1;
                        }
                    }
                }
                if ($mcls >= 0) {
                    $g->sp[$h][] = [$w, $f, $mcls];
                    $g->sp[$w][] = [$h, $f, $mcls];
                }
            }

            if (!preg_match_all('/^1 CHIL @([^@]+)@/m', (string) $row->f_gedcom, $m)) {
                continue;
            }
            foreach (array_unique($m[1]) as $c) {
                $nb = isset($nonBirth[$c . '|' . $f]);
                foreach ($g->fam[$f] as $p) {
                    if ($p === '' || $p === $c) {
                        continue;
                    }
                    $flags = [];
                    if ($nb) {
                        $flags[] = 'a';
                    }
                    foreach (['u', 'x'] as $s) {
                        if (($sex[$c] ?? '') === $s || ($sex[$p] ?? '') === $s) {
                            $flags[] = $s;
                        }
                    }
                    $cls = 0;
                    foreach ($flags as $flag) {
                        $t = $treat[$flag] ?? 'i';
                        if ($t === 'x') {
                            continue 2; // lien ignoré
                        }
                        if ($t === 'i') {
                            $cls = 1;
                        }
                    }
                    $gen         = !$nb && !isset($sex[$c]) && !isset($sex[$p]) ? 1 : 0; // lien génétique
                    $edges[$c][] = [$p, $cls, $f, $nb, $gen];
                    $raw[$p][$c] = min($raw[$p][$c] ?? 1, $cls);
                }
            }
        }

        foreach ($edges as $c => $list) {
            // filiations de naissance d'abord
            usort($list, static fn (array $a, array $b): int => (int) $a[3] <=> (int) $b[3]);
            $g->par[$c] = array_map(static fn (array $e): array => [$e[0], $e[1], $e[2], $e[4]], $list);

            // parents pour la numérotation Sosa : 1re famille ayant un lien normal
            foreach ($list as $e) {
                if ($e[1] === 0) {
                    [$h, $w] = $g->fam[$e[2]];
                    $father  = $mother = '';
                    foreach ($list as $e2) {
                        if ($e2[2] === $e[2] && $e2[1] === 0) {
                            if ($e2[0] === $h) {
                                $father = $h;
                            } elseif ($e2[0] === $w) {
                                $mother = $w;
                            }
                        }
                    }
                    $g->snum[$c] = [$father, $mother];
                    break;
                }
            }
        }

        // Enfants triés par naissance ; sans date = date de l'enfant précédent
        foreach ($raw as $p => $children) {
            $last = 0;
            $list = [];
            $i    = 0;
            foreach ($children as $c => $cls) {
                $c      = (string) $c;
                $jd     = $birth[$c] ?? $last;
                $last   = $jd;
                $list[] = [$jd, $i++, $c, $cls];
            }
            usort($list, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            $g->kids[(string) $p] = array_map(static fn (array $x): array => [$x[2], $x[3]], $list);
        }

        $g->sx = $sex;

        return $g;
    }

    /** Année grégorienne d'un jour julien */
    public static function jdYear(int $jd): int
    {
        $a = $jd + 32044;
        $b = intdiv(4 * $a + 3, 146097);
        $c = $a - intdiv(146097 * $b, 4);
        $d = intdiv(4 * $c + 3, 1461);
        $e = $c - intdiv(1461 * $d, 4);
        $m = intdiv(5 * $e + 2, 153);

        return 100 * $b + $d - 4800 + intdiv($m, 10);
    }

    /**
     * Année de naissance, ou estimation : mariage − 25, premier enfant − 30,
     * parent + 30, décès − 60.
     *
     * @return array{0:int,1:bool}|null [année, estimée]
     */
    public function yearOf(string $x): ?array
    {
        if (isset($this->by[$x])) {
            return [$this->by[$x], false];
        }
        $m = [];
        foreach ($this->sp[$x] ?? [] as [$s, $f]) {
            if (isset($this->my[$f])) {
                $m[] = $this->my[$f];
            }
        }
        if ($m !== []) {
            return [min($m) - 25, true];
        }
        $k = [];
        foreach ($this->kids[$x] ?? [] as [$c]) {
            if (isset($this->by[$c])) {
                $k[] = $this->by[$c];
            }
        }
        if ($k !== []) {
            return [min($k) - 30, true];
        }
        $p = [];
        foreach ($this->par[$x] ?? [] as $e) {
            if (isset($this->by[$e[0]])) {
                $p[] = $this->by[$e[0]];
            }
        }
        if ($p !== []) {
            return [max($p) + 30, true];
        }
        if (isset($this->dy[$x])) {
            return [$this->dy[$x] - 60, true];
        }

        return null;
    }

    /** Autre parent de l'enfant dans la famille qui le relie à $parent ('' si aucun). */
    public function coParent(string $child, string $parent): string
    {
        $best = null;
        foreach ($this->par[$child] ?? [] as $e) {
            if ($e[0] === $parent && ($best === null || $e[1] < $best[1])) {
                $best = $e;
            }
        }
        if ($best === null) {
            return '';
        }
        [$h, $w] = $this->fam[$best[2]];

        return $h === $parent ? $w : ($w === $parent ? $h : '');
    }

    /** Lien enfant → parent génétique (filiation de naissance, fiches de sexe connu) */
    public function isGenetic(string $child, string $parent): bool
    {
        foreach ($this->par[$child] ?? [] as $e) {
            if ($e[0] === $parent && ($e[3] ?? 1) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string,mixed> $a */
    public static function fromArray(array $a): ?self
    {
        if (($a['v'] ?? 0) !== self::VERSION) {
            return null;
        }
        $g        = new self();
        $g->stamp = (string) $a['s'];
        $g->fam   = $a['f'];
        $g->par   = $a['p'];
        $g->kids  = $a['k'];
        $g->snum  = $a['n'];
        $g->sp    = $a['m'] ?? [];
        $g->sx    = $a['x'] ?? [];
        $g->by    = $a['by'] ?? [];
        $g->dy    = $a['dy'] ?? [];
        $g->my    = $a['my'] ?? [];

        return $g;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return ['v' => self::VERSION, 's' => $this->stamp, 'f' => $this->fam, 'p' => $this->par, 'k' => $this->kids, 'n' => $this->snum, 'm' => $this->sp, 'x' => $this->sx, 'by' => $this->by, 'dy' => $this->dy, 'my' => $this->my];
    }

    /** @return array<int,array{0:string,1:int,2:string}> */
    public function parents(string $x, bool $normalOnly): array
    {
        $list = $this->par[$x] ?? [];

        return $normalOnly ? array_values(array_filter($list, static fn (array $e): bool => $e[1] === 0)) : $list;
    }

    /** @return array<int,array{0:string,1:int}> */
    public function children(string $x, bool $normalOnly): array
    {
        $list = $this->kids[$x] ?? [];

        return $normalOnly ? array_values(array_filter($list, static fn (array $e): bool => $e[1] === 0)) : $list;
    }

    /** @return array<int,string> enfants par lien normal, dans l'ordre de naissance */
    public function normalChildren(string $x): array
    {
        return array_column($this->children($x, true), 0);
    }

    /** Familles où $c est relié aux deux parents. @return array<int,string> */
    public function couples(string $c, bool $normalOnly): array
    {
        $count = [];
        foreach ($this->parents($c, $normalOnly) as [$p, $cls, $f]) {
            $count[$f] = ($count[$f] ?? 0) + 1;
        }

        return array_map('strval', array_keys(array_filter($count, static fn (int $n): bool => $n >= 2)));
    }

    /** Classe du lien enfant → parent (0 si au moins un lien normal), null si absent. */
    public function edgeClass(string $child, string $parent): ?int
    {
        $best = null;
        foreach ($this->par[$child] ?? [] as [$p, $cls]) {
            if ($p === $parent) {
                $best = $best === null ? $cls : min($best, $cls);
            }
        }

        return $best;
    }

    /** @return array<int,string> parents avant enfants */
    public function topologicalOrder(): array
    {
        $indeg = [];
        foreach ($this->par as $c => $list) {
            $indeg[(string) $c] = count($list);
            foreach ($list as $e) {
                $indeg[$e[0]] ??= 0;
            }
        }
        foreach ($this->kids as $p => $_) {
            $indeg[(string) $p] ??= 0;
        }

        $queue = [];
        foreach ($indeg as $n => $d) {
            if ($d === 0) {
                $queue[] = (string) $n;
            }
        }
        for ($h = 0; $h < count($queue); $h++) {
            $v = $queue[$h];
            foreach ($this->kids[$v] ?? [] as [$c]) {
                // un enfant peut être relié deux fois au même parent
                foreach ($this->par[$c] ?? [] as $e) {
                    if ($e[0] === $v && --$indeg[$c] === 0) {
                        $queue[] = $c;
                    }
                }
            }
        }

        return $queue;
    }

    /** @return array<int,string> ascendants (y compris $x) */
    public function ancestorsOf(string $x, bool $normalOnly = false): array
    {
        $seen  = [$x => true];
        $queue = [$x];
        for ($h = 0; $h < count($queue); $h++) {
            foreach ($this->parents($queue[$h], $normalOnly) as [$p]) {
                if (!isset($seen[$p])) {
                    $seen[$p] = true;
                    $queue[]  = $p;
                }
            }
        }

        return $queue;
    }

    /**
     * Ascendants / descendants (liens normaux) : nombre et générations.
     *
     * @return array{anc:int,anc_gen:int,desc:int,desc_gen:int}
     */
    public function stats(string $x): array
    {
        $up   = fn (string $v): array => array_column($this->parents($v, true), 0);
        $down = fn (string $v): array => $this->normalChildren($v);

        [$na, $ga] = self::reach($x, $up);
        [$nd, $gd] = self::reach($x, $down);

        return ['anc' => $na, 'anc_gen' => $ga, 'desc' => $nd, 'desc_gen' => $gd];
    }

    /**
     * Nombre de personnes atteintes et plus long chemin.
     *
     * @param callable(string):array<int,string> $next
     *
     * @return array{0:int,1:int}
     */
    private static function reach(string $x, callable $next): array
    {
        $seen  = [$x => true];
        $queue = [$x];
        for ($h = 0; $h < count($queue); $h++) {
            foreach ($next($queue[$h]) as $n) {
                if (!isset($seen[$n])) {
                    $seen[$n] = true;
                    $queue[]  = $n;
                }
            }
        }

        $height   = [];
        $visiting = [];
        $stack    = [[$x, false]];
        while ($stack !== []) {
            [$v, $done] = array_pop($stack);
            if ($done) {
                $m = 0;
                foreach ($next($v) as $n) {
                    $m = max($m, ($height[$n] ?? 0) + 1);
                }
                $height[$v] = $m;
                unset($visiting[$v]);
                continue;
            }
            if (isset($height[$v]) || isset($visiting[$v])) {
                continue;
            }
            $visiting[$v] = true;
            $stack[]      = [$v, true];
            foreach ($next($v) as $n) {
                if (!isset($height[$n]) && !isset($visiting[$n])) {
                    $stack[] = [$n, false];
                }
            }
        }

        return [count($seen) - 1, $height[$x] ?? 0];
    }

    /**
     * Branches reliant $x au cujus $c, classées en lignes directes,
     * collatérales et liens indirects. Un couple d'ancêtres compte pour
     * une seule branche.
     *
     * @param array<string,float> $up chemins ascendants cujus → individu (tous liens conservés)
     *
     * @return array<string,array{list:array<int,array<string,mixed>>,more:bool}>
     */
    public function branches(string $x, string $c, array $up, int $perGroup = 30): array
    {
        $max   = 400;
        $found = [];
        $queue = [[$x, [$x]]];
        $count = 0;

        for ($h = 0; $h < count($queue) && $h < 20000 && $count < $max; $h++) {
            [$a, $px]  = $queue[$h];
            $queue[$h] = null;
            $d         = count($px) > 1 ? $px[count($px) - 2] : null;
            $fromX     = array_reverse($px);

            if (($up[$a] ?? 0) > 0) {
                if ($a === $c) {
                    $this->addBranch($found, $fromX, 0, $a, null);
                    $count++;
                } else {
                    foreach ($this->downPaths($a, $c, $d, $up, $max - $count) as $pc) {
                        $fam = $d !== null ? $this->sharedCouple($a, $pc[1], $d) : null;
                        $this->addBranch($found, array_merge(array_reverse($pc), array_slice($fromX, 1)), count($pc) - 1, $a, $fam);
                        $count++;
                    }
                }
            }

            if (count($px) < self::MAX_DEPTH) {
                foreach ($this->parents($a, false) as [$p]) {
                    $queue[] = [$p, [...$px, $p]];
                }
            }
        }

        $groups = ['dir' => [], 'col' => [], 'ind' => []];
        foreach ($found as $b) {
            $groups[$b['type']][] = $b;
        }

        $out = [];
        foreach ($groups as $type => $list) {
            usort($list, static fn (array $a, array $b): int => [$a['up'] + $a['down'], $a['up']] <=> [$b['up'] + $b['down'], $b['up']]);
            $out[$type] = ['list' => array_slice($list, 0, $perGroup), 'more' => count($list) > $perGroup];
        }

        return $out;
    }

    /**
     * @param array<string,array<string,mixed>> $found
     * @param array<int,string>                 $path cujus … individu
     */
    private function addBranch(array &$found, array $path, int $up, string $top, ?string $fam): void
    {
        $cls = [];
        for ($i = 0; $i < count($path) - 1; $i++) {
            $cls[] = $i < $up
                ? ($this->edgeClass($path[$i], $path[$i + 1]) ?? 1)
                : ($this->edgeClass($path[$i + 1], $path[$i]) ?? 1);
        }

        $down = count($path) - 1 - $up;
        $type = in_array(1, $cls, true) ? 'ind' : ($up === 0 || $down === 0 ? 'dir' : 'col');
        $rank = ['dir' => 0, 'col' => 1, 'ind' => 2][$type];

        $keyPath       = $path;
        $keyPath[$up]  = $fam !== null ? 'F:' . $fam : $top;
        $key           = implode(',', $keyPath);

        $branch = ['top' => $top, 'up' => $up, 'down' => $down, 'path' => $path, 'cls' => $cls, 'type' => $type, 'rank' => $rank, 'fam' => $fam];

        if (!isset($found[$key])) {
            $found[$key] = $branch;
        } elseif ($rank < $found[$key]['rank']) {
            $found[$key] = $branch; // garder la variante du couple la plus « directe »
        } elseif ($rank === $found[$key]['rank'] && $fam !== null && ($this->fam[$fam][0] ?? '') === $top) {
            $found[$key] = $branch; // à égalité, le mari porte la branche
        }
    }

    /** Famille dont $a est parent avec un conjoint, reliant $k et $d tous deux aux deux parents. */
    private function sharedCouple(string $a, string $k, string $d): ?string
    {
        foreach ($this->par[$k] ?? [] as [$p, $cls, $f]) {
            if ($p !== $a) {
                continue;
            }
            [$h, $w] = $this->fam[$f];
            $o       = $h === $a ? $w : $h;
            if ($o === '') {
                continue;
            }
            $kInF = $dInF = [];
            foreach ($this->par[$k] as $e) {
                if ($e[2] === $f) {
                    $kInF[$e[0]] = true;
                }
            }
            foreach ($this->par[$d] ?? [] as $e) {
                if ($e[2] === $f) {
                    $dInF[$e[0]] = true;
                }
            }
            if (isset($kInF[$o], $dInF[$a], $dInF[$o])) {
                return $f;
            }
        }

        return null;
    }

    /**
     * Sens et classe du pas u → v : 'u' (v parent de u), 'd' (v enfant de u), 'm' (conjoints).
     *
     * @return array{0:string,1:int}
     */
    public function step(string $u, string $v): array
    {
        $c = $this->edgeClass($u, $v);
        if ($c !== null) {
            return ['u', $c];
        }
        $c = $this->edgeClass($v, $u);
        if ($c !== null) {
            return ['d', $c];
        }
        foreach ($this->sp[$u] ?? [] as [$s, $f, $cls]) {
            if ($s === $v) {
                return ['m', $cls];
            }
        }

        return ['m', 1];
    }

    /**
     * Parents par le sang de $x (liens normaux) avec le plus court chemin
     * en « Λ » : on monte puis on redescend.
     *
     * @return array<string,array<int,string>> individu => chemin x … individu
     */
    public function bloodPaths(string $x, int $maxLen = 14, int $maxNodes = 6000): array
    {
        $best    = [$x => [$x]];
        $buckets = [0 => [$x]];

        // ascendants
        for ($h = 0, $queue = [$x]; $h < count($queue); $h++) {
            $v = $queue[$h];
            if (count($best[$v]) > $maxLen) {
                continue;
            }
            foreach ($this->parents($v, true) as [$p]) {
                if (!isset($best[$p])) {
                    $best[$p]                       = [...$best[$v], $p];
                    $buckets[count($best[$p]) - 1][] = $p;
                    $queue[]                        = $p;
                }
            }
        }

        // descente depuis les ascendants, les plus courts chemins d'abord
        for ($len = 0; $len <= $maxLen && count($best) < $maxNodes; $len++) {
            foreach ($buckets[$len] ?? [] as $v) {
                foreach ($this->normalChildren($v) as $k) {
                    if (!isset($best[$k])) {
                        $best[$k]            = [...$best[$v], $k];
                        $buckets[$len + 1][] = $k;
                        if (count($best) >= $maxNodes) {
                            break 3;
                        }
                    }
                }
            }
        }

        return $best;
    }

    /** @return array<int,string> conjoints de $x */
    public function spousesOf(string $x): array
    {
        return array_column($this->sp[$x] ?? [], 0);
    }

    /**
     * Chemins par alliance (un seul mariage) : parent par le sang de la fiche,
     * marié à un parent par le sang du cujus.
     *
     * @param array<string,array<int,string>> $bx   x … A (parents par le sang de la fiche)
     * @param array<string,array<int,string>> $relC cujus … B (parents par le sang du cujus)
     *
     * @return array{list:array<int,array<string,mixed>>,more:bool}
     */
    public function alliances(array $bx, array $relC, int $limit = 200): array
    {
        $out  = [];
        $more = false;

        foreach ($bx as $a => $pa) {
            $a = (string) $a;
            foreach ($this->sp[$a] ?? [] as [$b, $f, $mcls]) {
                // B parent par le sang du cujus ; on écarte les doublons des liens par le sang
                if (!isset($relC[$b]) || isset($relC[$a]) || isset($bx[$b])) {
                    continue;
                }
                $pc    = $relC[$b];
                $nodes = array_merge($pc, array_reverse($pa)); // cujus … B, A … x
                if (count(array_unique($nodes)) !== count($nodes)) {
                    continue;
                }
                $mi    = count($pc) - 1; // index du pas de mariage
                $edges = [];
                for ($i = 0; $i < count($nodes) - 1; $i++) {
                    if ($i === $mi) {
                        $edges[] = ['m', $mcls, 'g20'];
                    } else {
                        [$dir, $cls] = $this->step($nodes[$i], $nodes[$i + 1]);
                        $edges[]     = [$dir, $cls, $i < $mi ? 'g20' : 'g50'];
                    }
                }
                if (count($out) >= $limit) {
                    $more = true;
                    break 2;
                }
                $out[] = ['nodes' => $nodes, 'edges' => $edges, 'top' => null, 'group' => 'all'];
            }
        }

        usort($out, static fn (array $p, array $q): int => count($p['nodes']) <=> count($q['nodes']));

        return ['list' => $out, 'more' => $more];
    }

    /** Année de mariage du couple $a–$b (la plus ancienne), ou null. */
    public function marriageYear(string $a, string $b): ?int
    {
        $best = null;
        foreach ($this->sp[$a] ?? [] as [$s, $f]) {
            if ($s === $b && isset($this->my[$f])) {
                $best = $best === null ? $this->my[$f] : min($best, $this->my[$f]);
            }
        }

        return $best;
    }

    /**
     * Descendants de $x par liens normaux, avec le plus court chemin x … descendant.
     *
     * @return array<string,array<int,string>>
     */
    public function descendantPaths(string $x, int $maxDepth = 14, int $maxNodes = 6000): array
    {
        $best  = [$x => [$x]];
        $queue = [$x];
        for ($h = 0; $h < count($queue) && count($best) < $maxNodes; $h++) {
            $v = $queue[$h];
            if (count($best[$v]) > $maxDepth) {
                continue;
            }
            foreach ($this->normalChildren($v) as $k) {
                if (!isset($best[$k])) {
                    $best[$k] = [...$best[$v], $k];
                    $queue[]  = $k;
                }
            }
        }

        return $best;
    }

    /**
     * Chemins par descendant commun : cujus ↓ … ↓ D ↑ … ↑ x, où D est un descendant
     * commun le plus proche (aucun de ses parents n'est lui-même descendant commun).
     *
     * @return array{list:array<int,array<string,mixed>>,more:bool}
     */
    public function commonDescendants(string $x, string $c, int $limit = 30): array
    {
        $dx = $this->descendantPaths($x);
        $dc = $this->descendantPaths($c);
        if (isset($dx[$c]) || isset($dc[$x])) {
            return ['list' => [], 'more' => false]; // lien direct
        }

        $common = array_intersect_key($dx, $dc);
        $out    = [];
        foreach ($common as $d => $_) {
            $d = (string) $d;
            foreach ($this->parents($d, true) as [$p]) {
                if (isset($common[$p])) {
                    continue 2; // enfant d'un descendant commun : écarté
                }
            }
            $path = array_merge($dc[$d], array_slice(array_reverse($dx[$d]), 1)); // cujus … D … x
            if (count(array_unique($path)) !== count($path)) {
                continue;
            }
            $down = count($dc[$d]) - 1;
            $out[] = ['path' => $path, 'down' => $down, 'up' => count($path) - 1 - $down, 'bottom' => $d];
        }

        usort($out, static fn (array $a, array $b): int => [count($a['path']), $a['down']] <=> [count($b['path']), $b['down']]);

        return ['list' => array_slice($out, 0, $limit), 'more' => count($out) > $limit];
    }

    /**
     * Chemins descendants de $a jusqu'au cujus $c, sans redescendre par $d.
     *
     * @param array<string,float> $up
     *
     * @return array<int,array<int,string>>
     */
    private function downPaths(string $a, string $c, ?string $d, array $up, int $limit): array
    {
        $out   = [];
        $stack = [[$a, [$a]]];

        while ($stack !== [] && count($out) < $limit) {
            [$v, $p] = array_pop($stack);
            if ($v === $c) {
                $out[] = $p;
                continue;
            }
            if (count($p) > self::MAX_DEPTH) {
                continue;
            }
            foreach (array_reverse($this->children($v, false)) as [$k]) {
                if (($up[$k] ?? 0) <= 0 || (count($p) === 1 && $k === $d) || in_array($k, $p, true)) {
                    continue;
                }
                $stack[] = [$k, [...$p, $k]];
            }
        }

        return $out;
    }
}

<?php

declare(strict_types=1);

namespace AbovilleSosa;

/**
 * Numérotation « Sosa-d'Aboville » à partir d'un cujus, sur les liens normaux :
 *  - ascendant : Sosa (cujus = 1, père = 2n, mère = 2n+1) ;
 *  - autre parent : Sosa de l'ancêtre le plus proche - d'Aboville depuis lui (12-1.3) ;
 *  - descendant du cujus : 1-2.1.
 *
 * Nombre de branches par individu :
 *  - dir : lignes directes (ascendance / descendance pure, liens normaux) ;
 *  - col : branches collatérales (liens normaux) ;
 *  - ind : branches passant par au moins un lien indirect.
 */
final class Numbering
{
    public const MAX_ALT = 5;

    /**
     * @return array<string,array{num:string,alt:array<int,string>,path:array<int,string>,up:float,dir:float,col:float,ind:float}>
     */
    public static function compute(TreeGraph $g, string $cujus): array
    {
        // 1. Ascendants
        $sosa = [$cujus => ['1']];
        $path = [$cujus => [$cujus]];
        $anc  = [$cujus];
        for ($h = 0; $h < count($anc); $h++) {
            $x = $anc[$h];
            foreach ($g->snum[$x] ?? ['', ''] as $i => $p) {
                if ($p === '') {
                    continue;
                }
                $n = self::doublePlus($sosa[$x][0], $i);
                if (!isset($sosa[$p])) {
                    $sosa[$p] = [$n];
                    $path[$p] = [...$path[$x], $p];
                    $anc[]    = $p;
                } elseif (count($sosa[$p]) <= self::MAX_ALT) {
                    $sosa[$p][] = $n;
                }
            }
        }

        $num = $alt = [];
        foreach ($sosa as $x => $list) {
            $num[$x] = $list[0];
            $alt[$x] = array_slice($list, 1);
        }

        // 2. Descendants des ascendants, ancêtre le plus proche d'abord
        foreach ($anc as $a) {
            $base  = $num[$a];
            $queue = [[$a, '']];
            for ($h = 0; $h < count($queue); $h++) {
                [$v, $suffix] = $queue[$h];
                $queue[$h]    = null;
                foreach ($g->normalChildren($v) as $i => $c) {
                    if (isset($num[$c])) {
                        continue;
                    }
                    $s        = $suffix === '' ? (string) ($i + 1) : $suffix . '.' . ($i + 1);
                    $num[$c]  = $base . '-' . $s;
                    $alt[$c]  = [];
                    $path[$c] = [...$path[$v], $c];
                    $queue[]  = [$c, $s];
                }
            }
        }

        // 3. Comptage des branches
        $order               = $g->topologicalOrder();
        [$uN, $dnN, $descN]  = self::paths($g, $order, $cujus, true);
        [$uT, $dnT]          = self::paths($g, $order, $cujus, false);

        $xrefs = array_keys($num + $uT + $dnT);
        $rows  = [];
        foreach ($xrefs as $x) {
            $x = (string) $x;
            if ($x === $cujus) {
                $rows[$x] = ['num' => '1', 'alt' => [], 'path' => [$x], 'up' => 1.0, 'dir' => 0.0, 'col' => 0.0, 'ind' => 0.0];
                continue;
            }
            $normal = ($uN[$x] ?? 0) + ($dnN[$x] ?? 0);
            $total  = ($uT[$x] ?? 0) + ($dnT[$x] ?? 0);
            $dir    = ($uN[$x] ?? 0) + ($descN[$x] ?? 0);
            $rows[$x] = [
                'num'  => $num[$x] ?? '',
                'alt'  => $alt[$x] ?? [],
                'path' => $path[$x] ?? [],
                'up'   => (float) ($uT[$x] ?? 0),
                'dir'  => (float) $dir,
                'col'  => (float) max(0, $normal - $dir),
                'ind'  => (float) max(0, $total - $normal),
            ];
        }

        return $rows;
    }

    /**
     * U(v)    = chemins ascendants cujus → v
     * Dn(v)   = chemins montant puis redescendant jusqu'à v (couple compté une fois)
     * Desc(v) = chemins descendants cujus → v
     *
     * @param array<int,string> $order
     *
     * @return array{0:array<string,float>,1:array<string,float>,2:array<string,float>}
     */
    private static function paths(TreeGraph $g, array $order, string $cujus, bool $normalOnly): array
    {
        $u = [$cujus => 1];
        for ($i = count($order) - 1; $i >= 0; $i--) {
            $v = $order[$i];
            if (($u[$v] ?? 0) > 0) {
                foreach ($g->parents($v, $normalOnly) as [$p]) {
                    $u[$p] = ($u[$p] ?? 0) + $u[$v];
                }
            }
        }

        $s = [];
        foreach ($order as $c) {
            if (($u[$c] ?? 0) > 0) {
                foreach ($g->couples($c, $normalOnly) as $f) {
                    $s[$f] = ($s[$f] ?? 0) + $u[$c];
                }
            }
        }

        $dn   = [];
        $desc = [$cujus => 1];
        foreach ($order as $c) {
            $uc = $u[$c] ?? 0;
            $d  = 0;
            $ds = 0;
            foreach ($g->parents($c, $normalOnly) as [$p]) {
                $d  += ($dn[$p] ?? 0) + ($u[$p] ?? 0) - $uc;
                $ds += $desc[$p] ?? 0;
            }
            foreach ($g->couples($c, $normalOnly) as $f) {
                $d -= ($s[$f] ?? 0) - $uc;
            }
            if ($d > 0) {
                $dn[$c] = $d;
            }
            if ($c !== $cujus && $ds > 0) {
                $desc[$c] = $ds;
            }
        }
        unset($desc[$cujus]);

        return [$u, $dn, $desc];
    }

    /** 2n + $add sur une chaîne décimale */
    public static function doublePlus(string $n, int $add): string
    {
        $carry = $add;
        $out   = '';
        for ($i = strlen($n) - 1; $i >= 0; $i--) {
            $v     = (ord($n[$i]) - 48) * 2 + $carry;
            $out   = chr(48 + $v % 10) . $out;
            $carry = intdiv($v, 10);
        }

        return $carry > 0 ? $carry . $out : $out;
    }

    /** floor(n / 2) sur une chaîne décimale */
    public static function half(string $n): string
    {
        $q   = '';
        $rem = 0;
        for ($i = 0, $len = strlen($n); $i < $len; $i++) {
            $v   = $rem * 10 + ord($n[$i]) - 48;
            $q  .= chr(48 + intdiv($v, 2));
            $rem = $v % 2;
        }
        $q = ltrim($q, '0');

        return $q === '' ? '0' : $q;
    }

    public static function sosaGeneration(string $n): int
    {
        $bits = 0;
        while ($n !== '0' && $n !== '') {
            $n = self::half($n);
            $bits++;
        }

        return $bits;
    }

    public static function formatCount(float $n): string
    {
        return $n < 1e15 ? number_format($n, 0, ',', "\u{202F}") : sprintf('%.2e', $n);
    }
}

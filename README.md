# Sosa-d'Aboville — webtrees module

Sosa-Stradonitz and d'Aboville numbering, kinship paths and an interactive
kinship web for [webtrees](https://webtrees.net) 2.2.

*Français et Deutsch : voir plus bas / siehe unten.*

- **Sidebar** on every individual page: the individual's number relative to one or more
  reference individuals (*de cujus*), the number of branches linking them, the theoretical
  shared DNA, and the paths themselves (direct lines, collateral branches, common descendants,
  marriages, indirect links).
- **“Links & S.-d'A.” tab**: a kinship web drawn on a time axis, showing how the current
  individual is linked to up to five reference individuals at once.
- **Chart** (Charts menu → “Kinship web”) with the same viewer.

## Requirements

- webtrees 2.2.x (tested with 2.2.6)
- PHP 8.3 or later (as required by webtrees 2.2)

## Installation

1. Download the latest `aboville-sosa-x.y.z.zip` from the
   [releases](https://github.com/Stedewa/webtrees-aboville-sosa/releases).
2. Unzip it into `modules_v4/`, so that you get `modules_v4/aboville-sosa/module.php`.
3. In *Control panel → Modules*, enable **Sosa-d'Aboville** as a sidebar, a tab and a chart.
4. Open any individual and press **+** in the sidebar to make them a reference individual.

To update, replace the `modules_v4/aboville-sosa` folder. webtrees tells administrators when
a new version is available.

## Numbering

| Who | Number | Example |
|---|---|---|
| Reference individual | 1 | 1 |
| Ancestor | Sosa-Stradonitz | 12 |
| Descendant of the reference individual | d'Aboville | 1-2.1 |
| Other relative | Sosa number of the nearest common ancestor, then d'Aboville | 12-1.3 |

When a couple are both ancestors, the man's number is used.

## Who sees what

- **Administrators and managers** keep the site list of reference individuals: **+** adds the
  current individual (hidden from visitors), 👪 shows or hides it for visitors, × removes it
  and ⋮⋮ reorders the list. Nothing needs a page reload.
- **Members** see the public list plus up to 3 individuals of their own.
- **Visitors** see the public list plus 1 individual of their own (kept in a cookie for 30 days).
- In the tab, anyone can also search for any individual of the tree and add them as a
  temporary reference for that visit.

Private individuals are drawn as “Private”, without dates, image or coat of arms.

## The kinship web

- Paths are sorted by kind: direct line, common ancestor, nearest common descendants, marriage,
  indirect link. One path is shown at first; each reference individual has its own slider,
  coloured by kind of link.
- Parents are joined by a horizontal brace whose point lies at the year of the marriage; a curve
  leads from it to the middle of each child's box. Branches are untangled to avoid crossings and
  spouses are placed on the outer side.
- ↺ ↻ rotate the drawing by 90°; the text always stays horizontal.
- ⚙ settings: box height (years), lifespan option (stacked cards up to the death, estimated deaths
  dashed), first and last year, years per cm, portrait or coat of arms, inheritance of the coat of
  arms (sons only or daughters too, exact surname or variants). Settings are kept in the browser;
  administrators can save them as the site defaults.
- **Coat of arms**: a media object of type *Coat of arms* linked to the individual. Without one,
  the coat of arms of the nearest ancestor in the paternal line with the same surname is shown.
- Click a box for its facts, **W** to open the individual's page, **PDF** for a vector PDF with
  clickable boxes: at true scale on a page of the right size (automatic), or on a chosen format
  from A0 to A4, portrait or landscape — reduced to fit, after a warning, if it is too small.

### Links from other modules

- `…/individual/I123/…#sa-ref=I45` opens the individual's page on the **Links & S.-d'A.** tab with
  I45 as the only reference shown (added for this visit if it is not in a list).
- The chart accepts any individual as reference: `module=_aboville-sosa_&action=Chart&xref=I123&ref=I45`.
- Used by Scripts4Webtrees (`show.kinship()` / `kinshipLink()`).

## Special links (administrators)

Adoptions and foster care, and individuals of unknown (U) or other (X) sex, can be treated as
*normal* links, as *indirect* links (dashed, listed separately) or *ignored*. Some sites use
U and X individuals as “pseudo-parents” to group people by surname or by place.

## Data and uninstalling

The module stores its numbers in the table `##sosa_aboville` (prefix as in your webtrees
configuration) and a cache file in `data/sosa-aboville/`. Numbers are recalculated at most once a
day when the tree has changed. *⚙ → Delete calculated data* empties them for a tree.

To uninstall, delete `modules_v4/aboville-sosa`, then if you wish the table `##sosa_aboville`
and the folder `data/sosa-aboville/`.

## Translations

The source texts are in English. Translations are in `resources/lang/<language>.po`
(French and German at present). To add a language, copy `resources/lang/messages.pot` to
`<language>.po` (for example `nl.po`), fill in the `msgstr` lines and open a pull request.

## Development

`tests/run-all.sh` runs the offline tests with PHP CLI (webtrees is imitated in
`tests/webtrees/stubs.php`). `tests/webtrees/shot.py` takes screenshots of the viewer with
Playwright and Chrome. `build.sh` builds the release zip.

## Licence

GNU General Public License v3.0 or later — see [LICENSE](LICENSE).

---

## Français

Module webtrees de numérotation **Sosa-Stradonitz et d'Aboville** à partir d'un ou plusieurs
individus de référence, avec un bloc latéral (numéros, branches, ADN théorique), un onglet
**« Liens & S.-d'A. »** (toile des liens sur un axe du temps, jusqu'à 5 références à la fois) et
un graphique « Toile ». Installation : décompresser le zip dans `modules_v4/`, puis activer le
module (barre latérale, onglet, graphique) dans *Panneau de configuration → Modules*.
Traduction : `resources/lang/fr.po`.

## Deutsch

webtrees-Modul für die **Sosa-Stradonitz- und d'Aboville-Nummerierung** ausgehend von einer oder
mehreren Bezugspersonen, mit Seitenleiste (Nummern, Zweige, theoretische gemeinsame DNA),
Registerkarte **„Verbindungen & S.-d'A.“** (Verwandtschaftsnetz auf einer Zeitachse, bis zu 5
Bezugspersonen gleichzeitig) und Diagramm „Verwandtschaftsnetz“. Installation: ZIP-Datei in
`modules_v4/` entpacken und das Modul (Seitenleiste, Registerkarte, Diagramm) unter
*Verwaltung → Module* aktivieren. Übersetzung: `resources/lang/de.po` — Korrekturen sind willkommen.
